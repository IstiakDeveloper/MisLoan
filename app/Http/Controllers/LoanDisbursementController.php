<?php

namespace App\Http\Controllers;

use App\Http\Requests\Member\DisburseLoanRequest;
use App\Models\Branch;
use App\Models\BranchBankAccount;
use App\Models\LoanAccount;
use App\Models\LoanApplication;
use App\Models\MemberPassbook;
use App\Models\Role;
use App\Models\Samity;
use App\Services\AccountingPeriodService;
use App\Services\Loans\LoanDisbursementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LoanDisbursementController extends Controller
{
    public function __construct(
        private readonly LoanDisbursementService $disbursements,
        private readonly AccountingPeriodService $periods
    ) {}

    public function proposals(Request $request): Response
    {
        $proposalTab = (string) $request->query('tab', 'ready_for_ho');
        if (! in_array($proposalTab, ['ready_for_ho', 'ho_pending'], true)) {
            $proposalTab = 'ready_for_ho';
        }

        $data = $this->buildPageData($request, function (Builder $q) use ($proposalTab) {
            if ($proposalTab === 'ho_pending') {
                $q->where('status', LoanApplication::STATUS_PENDING_HEAD_OFFICE)
                    ->orderByDesc('head_office_sent_at')
                    ->orderByDesc('id');
            } else {
                $q->where('status', LoanApplication::STATUS_READY_FOR_HEAD_OFFICE)
                    ->orderByDesc('reviewed_at')
                    ->orderByDesc('id');
            }
        });

        $baseCountQuery = $this->baseFilteredQuery($request);
        $data['proposalTab'] = $proposalTab;
        $data['proposalCounts'] = [
            'ready_for_ho' => (clone $baseCountQuery)->where('status', LoanApplication::STATUS_READY_FOR_HEAD_OFFICE)->count(),
            'ho_pending' => (clone $baseCountQuery)->where('status', LoanApplication::STATUS_PENDING_HEAD_OFFICE)->count(),
        ];

        return Inertia::render('LoanDisbursement/Proposals', $data);
    }

    public function eligible(Request $request): Response
    {
        $data = $this->buildPageData($request, function (Builder $q) {
            $q->where('status', LoanApplication::STATUS_PENDING_DISBURSEMENT)
                ->orderByDesc('reviewed_at')
                ->orderByDesc('id');
        });

        return Inertia::render('LoanDisbursement/Eligible', $data);
    }

    public function awaiting(Request $request): Response
    {
        $data = $this->buildPageData($request, function (Builder $q) {
            $q->where('status', LoanApplication::STATUS_AWAITING_TAKEUP)
                ->orderBy('planned_disbursement_date')
                ->orderByDesc('awaiting_takeup_at');
        });

        return Inertia::render('LoanDisbursement/Awaiting', $data);
    }

    public function index(Request $request): Response
    {
        $data = $this->buildPageData($request, function (Builder $q) {
            $q->where('status', LoanApplication::STATUS_DISBURSED)
                ->orderByDesc('disbursed_at')
                ->orderByDesc('id');
        }, includeLoanAccounts: true);

        return Inertia::render('LoanDisbursement/Index', $data);
    }

    public function disburse(DisburseLoanRequest $request, LoanApplication $loanApplication): RedirectResponse
    {
        abort_unless($this->canOperate($request->user()), 403);
        $this->assertAccessible($request->user(), (int) $loanApplication->branch_id);

        $result = $this->disbursements->disburseApplication($loanApplication, $request->validated(), $request->user());
        $accText = $result['loanAccount'] ? " (অ্যাকাউন্ট: {$result['loanAccount']->account_no})" : '';
        $pbText = isset($result['passbook']) && $result['passbook'] ? " • পাসবই: {$result['passbook']->book_code}" : '';

        return back()->with('success', 'ঋণ সফলভাবে বিতরণ ও অ্যাকাউন্টিং জার্নাল পোস্ট হয়েছে'.$accText.$pbText.'। নিট প্রদান: ৳'.number_format($result['netDisbursedAmount'], 2));
    }

    public function defer(Request $request, LoanApplication $loanApplication): RedirectResponse
    {
        abort_unless($this->canOperate($request->user()), 403);
        $this->assertAccessible($request->user(), (int) $loanApplication->branch_id);

        $data = $request->validate([
            'planned_disbursement_date' => ['nullable', 'date', 'after_or_equal:today'],
            'awaiting_note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->disbursements->deferToAwaitingTakeup($loanApplication, $data, $request->user());

        return back()->with('success', 'ঋণটি «পরে নিবে» (Awaiting Takeup) কিউতে রাখা হয়েছে।');
    }

    private function baseFilteredQuery(Request $request): Builder
    {
        $user = $request->user();
        $canSelectBranch = $this->isHeadOfficeOrAdmin($user);
        $branchId = $this->resolveBranchId($request);
        $samityId = $request->integer('samity_id') ?: null;
        $search = trim((string) $request->query('search', ''));

        return LoanApplication::query()
            ->with([
                'memberAdmission:id,applicant_name_bn,applicant_name_en,application_no,samity_id,mobile_number',
                'loanProduct:id,product_name,product_code,interest_rate,installment_type,number_of_installments,interest_calculation_type,service_charge,service_charge_per_thousand,duration_months',
                'samity:id,samity_name,samity_code',
                'branch:id,name,code,accounting_enabled',
            ])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && ! $canSelectBranch, fn ($q) => $q->where('branch_id', (int) ($user->branch_id ?? 0)))
            ->when($samityId, fn ($q) => $q->where('samity_id', $samityId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('application_no', 'like', "%{$search}%")
                        ->orWhereHas('memberAdmission', function ($m) use ($search) {
                            $m->where('applicant_name_bn', 'like', "%{$search}%")
                                ->orWhere('applicant_name_en', 'like', "%{$search}%")
                                ->orWhere('application_no', 'like', "%{$search}%");
                        });
                });
            });
    }

    /**
     * @param  callable(Builder): void  $applyScope
     * @return array<string, mixed>
     */
    private function buildPageData(Request $request, callable $applyScope, bool $includeLoanAccounts = false): array
    {
        $user = $request->user();
        $canSelectBranch = $this->isHeadOfficeOrAdmin($user);
        $branchId = $this->resolveBranchId($request);
        $samityId = $request->integer('samity_id') ?: null;
        $search = trim((string) $request->query('search', ''));
        $dayState = $branchId ? $this->periods->getBranchDayState($branchId) : null;

        $query = $this->baseFilteredQuery($request);
        $applyScope($query);
        $applications = $query->limit(100)->get();

        $loanAccountsByAppId = $includeLoanAccounts && $applications->isNotEmpty()
            ? LoanAccount::query()
                ->whereIn('loan_application_id', $applications->pluck('id'))
                ->get(['id', 'loan_application_id', 'account_no', 'principal_paisa', 'service_charge_paisa', 'disbursed_date'])
                ->keyBy('loan_application_id')
            : collect();

        $memberIds = $applications->pluck('member_admission_id')->filter()->unique()->values();
        $issuedPassbooksByMember = $memberIds->isNotEmpty()
            ? MemberPassbook::query()
                ->with('lot:id,lot_no')
                ->whereIn('member_admission_id', $memberIds)
                ->where('status', MemberPassbook::STATUS_ISSUED)
                ->orderByDesc('issued_at')
                ->get(['id', 'passbook_lot_id', 'member_admission_id', 'book_code'])
                ->unique('member_admission_id')
                ->keyBy('member_admission_id')
            : collect();

        $branchIds = $applications->pluck('branch_id')->filter()->unique()->values();
        $inStockCountsByBranch = $branchIds->isNotEmpty()
            ? MemberPassbook::query()
                ->whereIn('branch_id', $branchIds)
                ->where('status', MemberPassbook::STATUS_IN_STOCK)
                ->selectRaw('branch_id, COUNT(*) as cnt')
                ->groupBy('branch_id')
                ->pluck('cnt', 'branch_id')
            : collect();

        $nextPassbookByBranch = $branchIds->isNotEmpty()
            ? MemberPassbook::query()
                ->with('lot:id,lot_no')
                ->whereIn('branch_id', $branchIds)
                ->where('status', MemberPassbook::STATUS_IN_STOCK)
                ->orderBy('book_number')
                ->orderBy('id')
                ->get(['id', 'passbook_lot_id', 'branch_id', 'book_number', 'book_code'])
                ->unique('branch_id')
                ->keyBy('branch_id')
            : collect();

        $rows = $applications->map(function (LoanApplication $app) use (
            $loanAccountsByAppId,
            $issuedPassbooksByMember,
            $inStockCountsByBranch,
            $nextPassbookByBranch
        ) {
            $account = $loanAccountsByAppId->get($app->id);
            $memberPb = $app->member_admission_id ? $issuedPassbooksByMember->get($app->member_admission_id) : null;
            $nextPb = $nextPassbookByBranch->get($app->branch_id);

            return [
                'id' => $app->id,
                'application_no' => $app->application_no,
                'status' => $app->status,
                'branch_id' => $app->branch_id,
                'branch_code' => $app->branch?->code,
                'branch_name' => $app->branch?->name,
                'branch_accounting_enabled' => (bool) $app->branch?->accounting_enabled,
                'samity_code' => $app->samity?->samity_code,
                'samity_name' => $app->samity?->samity_name,
                'member_name' => $app->memberAdmission?->applicant_name_bn ?: ($app->memberAdmission?->applicant_name_en ?? 'N/A'),
                'member_code' => $app->memberAdmission?->application_no,
                'mobile_number' => $app->memberAdmission?->mobile_number,
                'product_id' => $app->loan_product_id,
                'product_name' => $app->loanProduct?->product_name,
                'product_code' => $app->loanProduct?->product_code,
                'purpose_of_loan' => $app->purpose_of_loan,
                'loan_term_months' => (int) ($app->loan_term_months ?: $app->loanProduct?->duration_months ?: 12),
                'requested_amount' => (float) ($app->requested_amount ?? 0),
                'approved_amount' => (float) ($app->approved_amount ?? $app->requested_amount ?? 0),
                'disbursed_amount' => (float) ($app->disbursed_amount ?? 0),
                'installment_amount' => (float) ($app->installment_amount ?? 0),
                'has_pending_amount_change' => $app->hasPendingAmountChange(),
                'installment_type' => $app->loanProduct?->installment_type ?? 'weekly',
                'interest_calculation_type' => $app->loanProduct?->interest_calculation_type ?? 'flat',
                'interest_rate' => (float) ($app->loanProduct?->interest_rate ?? $app->loanProduct?->service_charge ?? 0),
                'number_of_installments' => (int) ($app->number_of_installments ?: $app->loanProduct?->number_of_installments ?: 45),
                'reviewed_at' => $app->reviewed_at?->format('Y-m-d'),
                'approved_start_date' => $app->approved_start_date?->format('Y-m-d'),
                'planned_disbursement_date' => $app->planned_disbursement_date?->format('Y-m-d'),
                'awaiting_note' => $app->awaiting_note,
                'disbursed_at' => $app->disbursed_at?->format('Y-m-d'),
                'disbursement_method' => $app->disbursement_method,
                'disbursement_reference' => $app->disbursement_reference,
                'submitted_at' => $app->submitted_at?->format('Y-m-d'),
                'head_office_sent_at' => $app->head_office_sent_at?->format('Y-m-d'),
                'loan_account_id' => $account?->id,
                'loan_account_no' => $account?->account_no,
                'member_passbook_code' => $memberPb?->book_code,
                'member_passbook_lot' => $memberPb?->lot?->lot_no,
                'next_available_passbook_code' => $nextPb?->book_code,
                'next_available_passbook_lot' => $nextPb?->lot?->lot_no,
                'branch_passbook_in_stock_count' => (int) ($inStockCountsByBranch->get($app->branch_id) ?? 0),
            ];
        });

        $bankAccounts = $branchId
            ? BranchBankAccount::query()
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('bank_name')
                ->get(['id', 'bank_name', 'branch_name', 'account_number', 'is_default'])
            : collect();

        $samities = $branchId
            ? Samity::query()->where('branch_id', $branchId)->orderBy('samity_name')->get(['id', 'samity_name as name', 'samity_code as code'])
            : collect();

        return [
            'rows' => $rows,
            'filters' => [
                'branch_id' => $branchId,
                'samity_id' => $samityId,
                'search' => $search,
            ],
            'branch' => $branchId ? Branch::query()->find($branchId, ['id', 'name', 'code', 'accounting_enabled']) : null,
            'branches' => $canSelectBranch ? Branch::operational()->orderedByCode()->get(['id', 'name', 'code']) : [],
            'canSelectBranch' => $canSelectBranch,
            'dayState' => $dayState,
            'bankAccounts' => $bankAccounts,
            'samities' => $samities,
            'canOperate' => $this->canOperate($user),
        ];
    }

    private function resolveBranchId(Request $request): ?int
    {
        $user = $request->user();
        if (! $this->isHeadOfficeOrAdmin($user)) {
            return $user->branch_id ? (int) $user->branch_id : null;
        }

        $requested = $request->integer('branch_id');
        if ($requested > 0) {
            return $requested;
        }

        $activeOfficeId = $request->session()->get('active_office_branch_id');

        return $activeOfficeId ? (int) $activeOfficeId : null;
    }

    private function isHeadOfficeOrAdmin($user): bool
    {
        return (bool) ($user->has_all_access || in_array($user->role?->name, [Role::SUPER_ADMIN, Role::HEAD_OFFICE, Role::ED], true));
    }

    private function canOperate($user): bool
    {
        if ($user->is_read_only ?? false) {
            return false;
        }

        return (bool) ($user->has_all_access || in_array($user->role?->name, [
            Role::SUPER_ADMIN,
            Role::HEAD_OFFICE,
            Role::BRANCH_MANAGER,
            Role::BRANCH_USER,
        ], true));
    }

    private function assertAccessible($user, int $branchId): void
    {
        if ($this->isHeadOfficeOrAdmin($user)) {
            return;
        }

        abort_unless((int) $user->branch_id === $branchId, 403);
    }
}
