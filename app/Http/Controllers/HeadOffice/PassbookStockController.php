<?php

namespace App\Http\Controllers\HeadOffice;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MemberPassbook;
use App\Models\PassbookLot;
use App\Services\Passbooks\PassbookStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PassbookStockController extends Controller
{
    public function __construct(
        private readonly PassbookStockService $passbooks
    ) {}

    public function index(Request $request): Response
    {
        $branchId = $request->integer('branch_id') ?: null;
        $search = trim((string) $request->query('search', ''));

        $lots = PassbookLot::query()
            ->with(['branch:id,name,code,accounting_enabled', 'createdBy:id,name'])
            ->withCount([
                'passbooks as in_stock_count' => fn ($q) => $q->where('status', MemberPassbook::STATUS_IN_STOCK),
                'passbooks as issued_count' => fn ($q) => $q->where('status', MemberPassbook::STATUS_ISSUED),
                'passbooks as damaged_count' => fn ($q) => $q->whereIn('status', [MemberPassbook::STATUS_DAMAGED, MemberPassbook::STATUS_LOST]),
            ])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('lot_no', 'like', "%{$search}%")
                        ->orWhereHas('branch', fn ($b) => $b->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('issued_date')
            ->orderByDesc('id')
            ->limit(150)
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
                'notes' => $lot->notes,
                'branch_id' => $lot->branch_id,
                'branch_name' => $lot->branch?->name,
                'branch_code' => $lot->branch?->code,
                'branch_accounting_enabled' => (bool) $lot->branch?->accounting_enabled,
                'created_by_name' => $lot->createdBy?->name,
            ]);

        $branchSummary = Branch::operational()
            ->orderedByCode()
            ->withCount([
                'memberPassbooks as total_books',
                'memberPassbooks as in_stock_books' => fn ($q) => $q->where('status', MemberPassbook::STATUS_IN_STOCK),
                'memberPassbooks as issued_books' => fn ($q) => $q->where('status', MemberPassbook::STATUS_ISSUED),
            ])
            ->get(['id', 'name', 'code', 'accounting_enabled']);

        return Inertia::render('HeadOffice/PassbookStock/Index', [
            'lots' => $lots,
            'branchSummary' => $branchSummary,
            'branches' => Branch::operational()->orderedByCode()->get(['id', 'name', 'code', 'accounting_enabled']),
            'filters' => [
                'branch_id' => $branchId,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'lot_no' => ['required', 'string', 'max:64'],
            'prefix' => ['nullable', 'string', 'max:16'],
            'book_no_from' => ['required', 'integer', 'min:1'],
            'book_no_to' => ['required', 'integer', 'min:1', 'gte:book_no_from'],
            'issued_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'branch_id.required' => 'শাখা নির্বাচন করুন।',
            'lot_no.required' => 'লট নম্বর দিন।',
            'book_no_from.required' => 'শুরুর বই নম্বর দিন।',
            'book_no_to.gte' => 'শেষ বই নম্বর শুরুর বই নম্বরের চেয়ে ছোট হতে পারবে না।',
        ]);

        $validated['issued_date'] = $validated['issued_date'] ?? now('Asia/Dhaka')->toDateString();

        $lot = $this->passbooks->createLot($validated, (int) $request->user()->id);

        return back()->with('success', "লট {$lot->lot_no} ({$lot->total_books}টি পাসবুক) সফলভাবে {$lot->branch?->name} শাখায় স্টক করা হয়েছে।");
    }
}
