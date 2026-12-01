<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\MemberAdmission;
use App\Models\MemberPassbook;
use App\Models\PassbookLot;
use App\Services\AccountingPeriodService;
use App\Services\Passbooks\PassbookStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MemberPassbookController extends Controller
{
    public function __construct(
        private readonly PassbookStockService $passbooks,
        private readonly AccountingPeriodService $periods
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isHo = $user->isHeadOffice() || $user->isSuperAdmin();
        $branchId = $isHo
            ? ($request->integer('branch_id') ?: ($request->session()->get('active_office_branch_id') ? (int) $request->session()->get('active_office_branch_id') : null))
            : ($user->branch_id ? (int) $user->branch_id : null);

        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $passbooks = MemberPassbook::query()
            ->with([
                'lot:id,lot_no,issued_date',
                'branch:id,name,code,accounting_enabled',
                'memberAdmission:id,application_no,applicant_name_bn,applicant_name_en,mobile_number',
                'issuedBy:id,name',
            ])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && ! $isHo, fn ($q) => $q->where('branch_id', (int) ($user->branch_id ?? 0)))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('book_code', 'like', "%{$search}%")
                        ->orWhereHas('lot', fn ($l) => $l->where('lot_no', 'like', "%{$search}%"))
                        ->orWhereHas('memberAdmission', function ($m) use ($search) {
                            $m->where('applicant_name_bn', 'like', "%{$search}%")
                                ->orWhere('applicant_name_en', 'like', "%{$search}%")
                                ->orWhere('application_no', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('passbook_lot_id')
            ->orderBy('book_number')
            ->limit(1000)
            ->get()
            ->map(fn (MemberPassbook $pb) => [
                'id' => $pb->id,
                'passbook_lot_id' => $pb->passbook_lot_id,
                'book_code' => $pb->book_code,
                'book_number' => $pb->book_number,
                'lot_no' => $pb->lot?->lot_no,
                'lot_issued_date' => $pb->lot?->issued_date?->format('Y-m-d'),
                'branch_id' => $pb->branch_id,
                'branch_name' => $pb->branch?->name,
                'status' => $pb->status,
                'fee_amount' => (float) $pb->fee_amount,
                'member_admission_id' => $pb->member_admission_id,
                'member_name' => $pb->memberAdmission?->applicant_name_bn ?: $pb->memberAdmission?->applicant_name_en,
                'member_code' => $pb->memberAdmission?->application_no,
                'mobile_number' => $pb->memberAdmission?->mobile_number,
                'issued_at' => $pb->issued_at?->toIso8601String(),
                'issued_by_name' => $pb->issuedBy?->name,
                'remarks' => $pb->remarks,
            ]);

        $lots = PassbookLot::query()
            ->with('branch:id,name,code')
            ->withCount([
                'passbooks as in_stock_count' => fn ($q) => $q->where('status', MemberPassbook::STATUS_IN_STOCK),
                'passbooks as issued_count' => fn ($q) => $q->where('status', MemberPassbook::STATUS_ISSUED),
                'passbooks as damaged_count' => fn ($q) => $q->whereIn('status', [MemberPassbook::STATUS_DAMAGED, MemberPassbook::STATUS_LOST]),
            ])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && ! $isHo, fn ($q) => $q->where('branch_id', (int) ($user->branch_id ?? 0)))
            ->orderByDesc('issued_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PassbookLot $lot) => [
                'id' => $lot->id,
                'lot_no' => $lot->lot_no,
                'prefix' => $lot->prefix,
                'book_no_from' => $lot->book_no_from,
                'book_no_to' => $lot->book_no_to,
                'total_books' => $lot->total_books,
                'in_stock_count' => (int) $lot->in_stock_count,
                'issued_count' => (int) $lot->issued_count,
                'damaged_count' => (int) $lot->damaged_count,
                'issued_date' => $lot->issued_date?->format('Y-m-d'),
                'branch_name' => $lot->branch?->name,
            ]);

        $statsQuery = MemberPassbook::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when(! $branchId && ! $isHo, fn ($q) => $q->where('branch_id', (int) ($user->branch_id ?? 0)));

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'in_stock' => (clone $statsQuery)->where('status', MemberPassbook::STATUS_IN_STOCK)->count(),
            'issued' => (clone $statsQuery)->where('status', MemberPassbook::STATUS_ISSUED)->count(),
            'damaged_lost' => (clone $statsQuery)->whereIn('status', [MemberPassbook::STATUS_DAMAGED, MemberPassbook::STATUS_LOST])->count(),
        ];

        $membersWithoutPassbook = $branchId
            ? MemberAdmission::query()
                ->where('branch_id', $branchId)
                ->where('status', 'approved')
                ->whereDoesntHave('passbooks', fn ($q) => $q->where('status', MemberPassbook::STATUS_ISSUED))
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'application_no', 'applicant_name_bn', 'applicant_name_en', 'mobile_number'])
                ->map(fn (MemberAdmission $m) => [
                    'id' => $m->id,
                    'application_no' => $m->application_no,
                    'name' => $m->applicant_name_bn ?: $m->applicant_name_en,
                    'mobile_number' => $m->mobile_number,
                ])
            : collect();

        $dayState = $branchId ? $this->periods->getBranchDayState($branchId) : null;

        return Inertia::render('MemberPassbooks/Index', [
            'passbooks' => $passbooks,
            'lots' => $lots,
            'stats' => $stats,
            'membersWithoutPassbook' => $membersWithoutPassbook,
            'nextAvailableBook' => $branchId ? $this->passbooks->getNextAvailablePassbook($branchId)?->only(['id', 'book_code', 'book_number']) : null,
            'branch' => $branchId ? Branch::query()->find($branchId, ['id', 'name', 'code', 'accounting_enabled']) : null,
            'branches' => $isHo ? Branch::operational()->orderedByCode()->get(['id', 'name', 'code', 'accounting_enabled']) : [],
            'canSelectBranch' => $isHo,
            'dayState' => $dayState,
            'filters' => [
                'branch_id' => $branchId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'member_admission_id' => ['required', 'integer', 'exists:member_admissions,id'],
            'passbook_id' => ['nullable', 'integer', 'exists:member_passbooks,id'],
        ]);

        $member = MemberAdmission::query()->findOrFail($validated['member_admission_id']);
        $user = $request->user();
        $isHo = $user->isHeadOffice() || $user->isSuperAdmin();
        if (! $isHo && (int) $user->branch_id !== (int) $member->branch_id) {
            abort(403);
        }

        $dayState = $this->periods->getBranchDayState((int) $member->branch_id);
        $businessDate = $dayState['has_open_day'] && ! empty($dayState['business_date'])
            ? (string) $dayState['business_date']
            : null;

        $pb = $this->passbooks->assignPassbookToMember(
            $member,
            (int) $user->id,
            null,
            isset($validated['passbook_id']) ? (int) $validated['passbook_id'] : null,
            true,
            $businessDate
        );

        return back()->with('success', "সদস্য {$member->application_no}-কে পাসবই {$pb->book_code} (ফি: ৳10.00) সফলভাবে ইস্যু করা হয়েছে।");
    }

    public function updateStatus(Request $request, MemberPassbook $passbook): RedirectResponse
    {
        $user = $request->user();
        $isHo = $user->isHeadOffice() || $user->isSuperAdmin();
        if (! $isHo && (int) $user->branch_id !== (int) $passbook->branch_id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:damaged,lost,closed'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $this->passbooks->markPassbookStatus($passbook, $validated['status'], $validated['remarks'] ?? null);

        return back()->with('success', "পাসবই {$passbook->book_code}-এর স্ট্যাটাস আপডেট করা হয়েছে।");
    }
}
