<?php

namespace App\Services\Members;

use App\Models\Branch;
use App\Models\BranchAccountingPeriod;
use App\Models\MemberAdmission;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingDefaults;
use Illuminate\Support\Facades\DB;

class MemberAdmissionFeeService
{
    public const DEFAULT_ADMISSION_FEE_AMOUNT = 10.00;

    public function __construct(
        private readonly JournalService $journals,
        private readonly PostingDefaults $defaults
    ) {}

    /**
     * Called when a MemberAdmission is approved.
     * For Pilot (accounting_enabled) branches:
     * - If the branch has an open business day, immediately auto-post Cash -> Admission Fee (10 BDT) journal.
     * - Otherwise leave admission_fee_status as 'pending' so it auto-posts when the branch opens its business day.
     */
    public function handleApproved(MemberAdmission $admission, ?int $actorId = null): void
    {
        $branch = Branch::query()->find($admission->branch_id);
        if (! $branch || ! $branch->accounting_enabled) {
            return;
        }

        if ($admission->admission_fee_status === 'collected' || $admission->admission_fee_journal_id !== null) {
            return;
        }

        $feeAmount = (float) ($admission->admission_fee_amount ?? 0);
        if ($feeAmount <= 0) {
            $feeAmount = self::DEFAULT_ADMISSION_FEE_AMOUNT;
            MemberAdmission::query()->whereKey($admission->id)->update([
                'admission_fee_amount' => $feeAmount,
                'admission_fee_status' => 'pending',
            ]);
        }

        $openDay = BranchAccountingPeriod::query()
            ->where('branch_id', $branch->id)
            ->where('kind', BranchAccountingPeriod::KIND_DAY)
            ->where('status', BranchAccountingPeriod::STATUS_OPEN)
            ->orderByDesc('period_date')
            ->first();

        if (! $openDay) {
            return;
        }

        $resolvedActorId = $actorId ?: (int) ($admission->reviewed_by ?: $admission->created_by ?: 1);
        $this->collectFee($admission, $openDay->period_date->toDateString(), $resolvedActorId);
    }

    /**
     * Auto-post any pending admission fees for a Pilot branch when it opens a business day.
     */
    public function collectPendingForBranchOnDayOpen(int $branchId, string $businessDate, int $actorId): int
    {
        $branch = Branch::query()->find($branchId);
        if (! $branch || ! $branch->accounting_enabled) {
            return 0;
        }

        $pendingAdmissions = MemberAdmission::query()
            ->where('branch_id', $branchId)
            ->where('status', 'approved')
            ->where('admission_fee_status', 'pending')
            ->whereNull('admission_fee_journal_id')
            ->get();

        $count = 0;
        foreach ($pendingAdmissions as $admission) {
            $this->collectFee($admission, $businessDate, $actorId);
            $count++;
        }

        return $count;
    }

    public function collectFee(MemberAdmission $admission, string $businessDate, int $actorId): MemberAdmission
    {
        return DB::transaction(function () use ($admission, $businessDate, $actorId) {
            $locked = MemberAdmission::query()->lockForUpdate()->findOrFail($admission->id);

            if ($locked->admission_fee_status === 'collected' && $locked->admission_fee_journal_id !== null) {
                return $locked;
            }

            $branch = Branch::query()->find($locked->branch_id);
            if (! $branch || ! $branch->accounting_enabled) {
                return $locked;
            }

            $cashId = $this->defaults->resolveAccountId('cash_in_hand', null, null, (int) $locked->branch_id);
            $incomeId = $this->defaults->resolveAccountId('admission_fee_income', null, null, (int) $locked->branch_id);
            if (! $cashId || ! $incomeId) {
                return $locked;
            }

            $feeAmount = (float) ($locked->admission_fee_amount ?? 0) > 0
                ? (float) $locked->admission_fee_amount
                : self::DEFAULT_ADMISSION_FEE_AMOUNT;

            $feePaisa = Money::toPaisa(number_format($feeAmount, 2, '.', ''));
            $memberName = $locked->applicant_name_bn ?: $locked->applicant_name_en ?: $locked->application_no;

            $journal = $this->journals->postEntry(
                (int) $locked->branch_id,
                $businessDate,
                "Member admission fee ({$locked->application_no} - {$memberName})",
                [
                    ['ledger_account_id' => $cashId, 'debit_paisa' => $feePaisa, 'credit_paisa' => 0],
                    ['ledger_account_id' => $incomeId, 'debit_paisa' => 0, 'credit_paisa' => $feePaisa],
                ],
                "member-adm-fee:{$locked->id}",
                $actorId
            );

            MemberAdmission::query()->whereKey($locked->id)->update([
                'admission_fee_amount' => $feeAmount,
                'admission_fee_status' => 'collected',
                'admission_fee_collected_at' => now(),
                'admission_fee_journal_id' => $journal->id,
            ]);

            return $locked->fresh();
        });
    }
}
