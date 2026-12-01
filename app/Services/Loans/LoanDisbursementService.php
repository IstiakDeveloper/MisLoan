<?php

namespace App\Services\Loans;

use App\Models\Branch;
use App\Models\LoanAccount;
use App\Models\LoanApplication;
use App\Models\LoanProduct;
use App\Models\MemberPassbook;
use App\Models\User;
use App\Services\Accounting\Money;
use App\Services\NotificationService;
use App\Services\Passbooks\PassbookStockService;
use App\Support\NumberToWordsBangla;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanDisbursementService
{
    public function __construct(
        private readonly LoanLedgerService $loanLedger,
        private readonly NotificationService $notifications,
        private readonly PassbookStockService $passbooks
    ) {}

    /**
     * Disburse an approved loan application atomically with LoanAccount, Installment Schedule, and GL Auto-Entry.
     *
     * @param  array<string, mixed>  $validated
     * @return array{application: LoanApplication, loanAccount: ?LoanAccount, disbursedAmount: float, netDisbursedAmount: float}
     */
    public function disburseApplication(LoanApplication $application, array $validated, User $actor): array
    {
        $application->loadMissing(['loanProduct', 'memberAdmission', 'submittedBy']);

        if ($application->status !== LoanApplication::STATUS_PENDING_DISBURSEMENT || $application->hasPendingAmountChange()) {
            throw ValidationException::withMessages([
                'disbursement' => [
                    $application->hasPendingAmountChange()
                        ? 'পরিমাণ পরিবর্তনের অনুমোদন না হওয়া পর্যন্ত ঋণ বিতরণ করা যাবে না।'
                        : 'শুধু বিতরণের অপেক্ষায় থাকা ঋণ বিতরণ করা যাবে।',
                ],
            ]);
        }

        $approvedAmount = (float) ($application->approved_amount ?? $application->requested_amount ?? 0);
        $loanProduct = $application->loanProduct;
        $disbursementDate = Carbon::parse((string) $validated['disbursement_date'])->toDateString();
        $disbursedAt = Carbon::parse($disbursementDate)->startOfDay();

        $disbursedAmount = isset($validated['disbursed_amount']) && (float) $validated['disbursed_amount'] > 0
            ? (float) $validated['disbursed_amount']
            : $approvedAmount;

        $branch = Branch::query()->find($application->branch_id);
        $isAccountingPilot = (bool) ($branch?->accounting_enabled);
        $existingPassbook = null;
        $needsAutoPassbook = false;

        $formFee = round(max(0, (float) ($validated['form_fee_amount'] ?? 0)), 2);
        $passbookFee = round(max(0, (float) ($validated['passbook_fee_amount'] ?? 0)), 2);

        if ($isAccountingPilot) {
            $member = $application->memberAdmission;
            if (! $member) {
                throw ValidationException::withMessages([
                    'passbook' => ['সদস্যের তথ্য পাওয়া যায়নি; পাসবুক ছাড়া ঋণ বিতরণ সম্ভব নয়।'],
                ]);
            }

            $existingPassbook = $this->passbooks->findActivePassbookForMember($member);
            if (! $existingPassbook) {
                if (! $this->passbooks->getNextAvailablePassbook((int) $application->branch_id)) {
                    throw ValidationException::withMessages([
                        'passbook' => ['এই শাখায় কোনো পাসবুক স্টক অবশিষ্ট নেই। পাসবুক ছাড়া ঋণ বিতরণ সম্ভব নয় — হেড অফিস থেকে স্টক সংগ্রহ করুন।'],
                    ]);
                }
                $needsAutoPassbook = true;
            }
            // Passbook fee (10 BDT) is collected via a separate Cash -> Fee journal, never deducted from loan principal.
            $passbookFee = 0.0;
        }

        $riskFund = round(max(0, (float) ($validated['risk_fund_amount'] ?? 0)), 2);
        $mandatorySavings = round(max(0, (float) ($validated['mandatory_savings_amount'] ?? 0)), 2);
        $totalDeductions = $formFee + $passbookFee + $riskFund + $mandatorySavings;

        if ($totalDeductions >= $disbursedAmount) {
            throw ValidationException::withMessages([
                'disbursed_amount' => ['মোট কর্তন বিতরণকৃত আসল ঋণের সমান বা বেশি হতে পারবে না।'],
            ]);
        }

        $netDisbursedAmount = round($disbursedAmount - $totalDeductions, 2);

        $rawMode = strtolower((string) ($validated['payment_mode'] ?? $validated['disbursement_method'] ?? 'cash'));
        $paymentMode = in_array($rawMode, ['bank', 'cheque'], true) ? $rawMode : 'cash';
        $branchBankAccountId = isset($validated['branch_bank_account_id']) && $validated['branch_bank_account_id'] !== ''
            ? (int) $validated['branch_bank_account_id']
            : null;
        $bankReference = filled($validated['disbursement_reference'] ?? null)
            ? trim((string) $validated['disbursement_reference'])
            : null;
        $narration = filled($validated['disbursement_narration'] ?? null)
            ? trim((string) $validated['disbursement_narration'])
            : null;

        $frequency = strtolower((string) ($validated['installment_frequency'] ?? $loanProduct?->installment_type ?? 'weekly')) === 'monthly'
            ? 'monthly'
            : 'weekly';
        $pricingMethod = strtolower((string) ($validated['pricing_method'] ?? $loanProduct?->interest_calculation_type ?? 'flat')) === 'declining'
            ? 'declining'
            : 'flat';
        $installmentCount = max(1, (int) ($validated['installment_count'] ?? $application->number_of_installments ?: $loanProduct?->number_of_installments ?: 45));
        $annualRate = isset($validated['annual_rate']) && $validated['annual_rate'] !== ''
            ? (float) $validated['annual_rate']
            : (float) ($loanProduct?->interest_rate ?? $loanProduct?->service_charge ?? 0);

        $firstDueDate = filled($validated['first_due_date'] ?? null)
            ? Carbon::parse((string) $validated['first_due_date'])->toDateString()
            : ($application->approved_start_date
                ? CarbonImmutable::parse($application->approved_start_date)->toDateString()
                : ($frequency === 'monthly'
                    ? CarbonImmutable::parse($disbursementDate)->addMonth()->toDateString()
                    : CarbonImmutable::parse($disbursementDate)->addWeek()->toDateString()));

        $totServiceCharge = $this->calculateTotalServiceCharge($disbursedAmount, $loanProduct);
        $totalRepayable = $disbursedAmount + $totServiceCharge;
        $newInstallmentAmount = $installmentCount > 0
            ? round($totalRepayable / $installmentCount, 2)
            : $application->installment_amount;

        $assignedPassbook = null;
        $loanAccount = DB::transaction(function () use (
            $application,
            $actor,
            $disbursementDate,
            $disbursedAt,
            $disbursedAmount,
            $totServiceCharge,
            $totalRepayable,
            $newInstallmentAmount,
            $paymentMode,
            $branchBankAccountId,
            $bankReference,
            $firstDueDate,
            $formFee,
            $passbookFee,
            $riskFund,
            $mandatorySavings,
            $narration,
            $frequency,
            $pricingMethod,
            $installmentCount,
            $annualRate,
            $needsAutoPassbook,
            &$assignedPassbook
        ) {
            $wordsDisbursed = NumberToWordsBangla::convert($disbursedAmount);

            $agreementData = is_array($application->loan_agreement_data) ? $application->loan_agreement_data : [];
            if ($agreementData !== []) {
                $agreementData['loan_amount'] = $disbursedAmount;
                $agreementData['loan_amount_words'] = $wordsDisbursed ? $wordsDisbursed.' টাকা' : '';
                $agreementData['service_charge'] = $totServiceCharge;
                $agreementData['total_amount'] = $totalRepayable;
                $agreementData['installment_amount'] = $newInstallmentAmount;
                $agreementData['last_installment_amount'] = $newInstallmentAmount;
            }

            $guarantorInfo = is_array($application->guarantor_info) ? $application->guarantor_info : [];
            if ($guarantorInfo !== []) {
                $guarantorLoanAmount = (float) round($totalRepayable);
                $guarantorWords = NumberToWordsBangla::convert($guarantorLoanAmount);
                $guarantorInfo['loan_amount'] = $guarantorLoanAmount;
                $guarantorInfo['loan_amount_words'] = $guarantorWords ? $guarantorWords.' টাকা' : '';
            }

            $nomineeInfo = is_array($application->nominee_info) ? $application->nominee_info : [];
            if ($nomineeInfo !== []) {
                $nomineeInfo['loan_amount_received'] = $disbursedAmount;
                $nomineeInfo['loan_amount_words'] = $wordsDisbursed ? $wordsDisbursed.' টাকা' : '';
            }

            $assetInfo = is_array($application->asset_info) ? $application->asset_info : [];
            if ($assetInfo !== []) {
                $assetInfo['current_loan_demand'] = $disbursedAmount;
                $assetInfo['recommended_loan_amount'] = $disbursedAmount;
            }

            $businessPlan = is_array($application->business_plan) ? $application->business_plan : [];
            if ($businessPlan !== []) {
                $businessPlan['final_approved_loan_amount_digits'] = (string) $disbursedAmount;
                $businessPlan['final_approved_loan_amount_words'] = $wordsDisbursed ? $wordsDisbursed.' টাকা' : '';
                $businessPlan['applied_loan_amount'] = (string) $disbursedAmount;
                $businessPlan['fund_applied_loan'] = (string) $disbursedAmount;
            }

            $approvalDate = null;
            if ($businessPlan !== []) {
                $approvalDate = $application->reviewed_at?->format('Y-m-d')
                    ?: $application->approvals()
                        ->where('status', 'approved')
                        ->orderByDesc('approved_at')
                        ->value('approved_at');
                $approvalDate = $approvalDate instanceof \DateTimeInterface
                    ? $approvalDate->format('Y-m-d')
                    : ($approvalDate ? Carbon::parse($approvalDate)->toDateString() : now()->toDateString());
            }

            $stamped = $application->stampDisbursementDateOnForms(
                $disbursementDate,
                $agreementData,
                $guarantorInfo,
                $nomineeInfo,
                $assetInfo,
                $businessPlan,
                $approvalDate,
            );

            $updateData = [
                'status' => LoanApplication::STATUS_DISBURSED,
                'disbursed_amount' => $disbursedAmount,
                'installment_amount' => $newInstallmentAmount,
                'disbursed_by' => $actor->id,
                'disbursed_at' => $disbursedAt,
                'disbursement_method' => $paymentMode,
                'disbursement_reference' => $bankReference,
                'branch_bank_account_id' => $branchBankAccountId,
                'first_due_date' => $firstDueDate,
                'form_fee_amount' => $formFee,
                'passbook_fee_amount' => $passbookFee,
                'risk_fund_amount' => $riskFund,
                'mandatory_savings_amount' => $mandatorySavings,
                'disbursement_narration' => $narration,
            ];

            if ($stamped['loan_agreement_data'] !== []) {
                $updateData['loan_agreement_data'] = $stamped['loan_agreement_data'];
            }
            if ($stamped['guarantor_info'] !== []) {
                $updateData['guarantor_info'] = $stamped['guarantor_info'];
            }
            if ($stamped['nominee_info'] !== []) {
                $updateData['nominee_info'] = $stamped['nominee_info'];
            }
            if ($stamped['asset_info'] !== []) {
                $updateData['asset_info'] = $stamped['asset_info'];
            }
            if ($stamped['business_plan'] !== []) {
                $updateData['business_plan'] = $stamped['business_plan'];
            }

            LoanApplication::query()->whereKey($application->id)->update($updateData);

            if ($needsAutoPassbook && $application->memberAdmission) {
                $assignedPassbook = $this->passbooks->assignPassbookToMember(
                    $application->memberAdmission,
                    (int) $actor->id,
                    $application->id,
                    null,
                    true,
                    $disbursementDate
                );
            }

            $existingAccount = LoanAccount::query()->where('loan_application_id', $application->id)->first();
            if ($existingAccount) {
                return $existingAccount;
            }

            $branch = Branch::query()->find($application->branch_id);
            if (! $branch?->accounting_enabled || ! $application->member_admission_id || ! $application->loan_product_id) {
                return null;
            }

            return $this->loanLedger->createAndDisburse(
                (int) $application->branch_id,
                (int) $application->member_admission_id,
                (int) $application->loan_product_id,
                Money::toPaisa(number_format($disbursedAmount, 2, '.', '')),
                $annualRate,
                $installmentCount,
                $pricingMethod,
                $frequency,
                $disbursementDate,
                $firstDueDate,
                $paymentMode,
                (int) $actor->id,
                $application->id,
                $branchBankAccountId,
                $bankReference,
                [
                    'form_fee_paisa' => Money::toPaisa(number_format($formFee, 2, '.', '')),
                    'passbook_fee_paisa' => Money::toPaisa(number_format($passbookFee, 2, '.', '')),
                    'risk_fund_paisa' => Money::toPaisa(number_format($riskFund, 2, '.', '')),
                    'mandatory_savings_paisa' => Money::toPaisa(number_format($mandatorySavings, 2, '.', '')),
                    'narration' => $narration ?: "Loan disbursement {$application->application_no}",
                ]
            );
        });

        if ($application->submittedBy) {
            $this->notifications->send(
                users: $application->submittedBy,
                type: 'loan_application',
                title: 'ঋণ বিতরণ সফলভাবে সম্পন্ন হয়েছে',
                message: "ঋণ আবেদন নং {$application->application_no} ({$application->memberAdmission?->applicant_name_bn}) এর ঋণ বিতরণ করা হয়েছে। পরিমাণ: ".number_format($disbursedAmount).' টাকা।',
                notifiable: $application,
                actionUrl: "/member/loan-applications/{$application->id}",
                details: [
                    'আবেদন নং' => $application->application_no,
                    'সদস্যের নাম' => $application->memberAdmission?->applicant_name_bn ?: ($application->memberAdmission?->applicant_name_en ?? 'N/A'),
                    'বিতরণকৃত ঋণ' => number_format($disbursedAmount).' টাকা',
                    'নিট নগদ/ব্যাংক' => number_format($netDisbursedAmount).' টাকা',
                    'বিতরণের তারিখ' => $disbursementDate,
                ]
            );
        }

        return [
            'application' => $application->fresh(['loanProduct', 'memberAdmission']),
            'loanAccount' => $loanAccount,
            'passbook' => $assignedPassbook ?? $existingPassbook,
            'disbursedAmount' => $disbursedAmount,
            'netDisbursedAmount' => $netDisbursedAmount,
        ];
    }

    /**
     * Mark a pending_disbursement loan as awaiting_takeup ("পরে নিবে").
     *
     * @param  array<string, mixed>  $data
     */
    public function deferToAwaitingTakeup(LoanApplication $application, array $data, User $actor): LoanApplication
    {
        if ($application->status !== LoanApplication::STATUS_PENDING_DISBURSEMENT) {
            throw ValidationException::withMessages([
                'defer' => ['শুধু বিতরণ অপেক্ষায় থাকা ঋণ «পরে নেবে» কিউতে রাখা যাবে।'],
            ]);
        }

        $application->update([
            'status' => LoanApplication::STATUS_AWAITING_TAKEUP,
            'awaiting_takeup_at' => now(),
            'awaiting_takeup_by' => $actor->id,
            'awaiting_note' => $data['awaiting_note'] ?? $application->awaiting_note,
            'planned_disbursement_date' => $data['planned_disbursement_date'] ?? $application->planned_disbursement_date,
        ]);

        return $application->fresh();
    }

    private function calculateTotalServiceCharge(float $amount, ?LoanProduct $loanProduct): float
    {
        if ($amount <= 0 || ! $loanProduct) {
            return 0;
        }

        $scPerThousand = (float) ($loanProduct->service_charge_per_thousand ?? 0);
        if ($scPerThousand > 0) {
            return round(($amount / 1000) * $scPerThousand);
        }

        $rate = (float) ($loanProduct->interest_rate ?? $loanProduct->service_charge ?? 0);
        if ($rate <= 0) {
            $intFactor = (float) ($loanProduct->interest_installment_factor ?? 0);
            $installments = (int) ($loanProduct->number_of_installments ?? 0);
            if ($intFactor > 0 && $installments > 0) {
                return round($amount * $intFactor * $installments);
            }

            return 0;
        }

        $installmentType = strtolower((string) ($loanProduct->installment_type ?? ''));
        $productName = strtolower((string) ($loanProduct->product_name ?? ''));
        $productCode = strtolower((string) ($loanProduct->product_code ?? ''));
        $isLump = $installmentType === 'lump_sum'
            || str_contains($installmentType, 'lump')
            || str_contains($productName, 'sufolon')
            || str_starts_with($productCode, '4.');

        if ($isLump) {
            $months = max(1, (int) ($loanProduct->duration_months ?? 12));

            return round($amount * ($rate / 100) * ($months / 12));
        }

        return round($amount * ($rate / 100));
    }
}
