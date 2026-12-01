<?php

namespace App\Services\Passbooks;

use App\Models\Branch;
use App\Models\MemberAdmission;
use App\Models\MemberPassbook;
use App\Models\PassbookLot;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingDefaults;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PassbookStockService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly PostingDefaults $defaults
    ) {}

    /**
     * Create a branch-wise passbook lot from Head Office and generate individual serial rows.
     *
     * @param  array{branch_id: int, lot_no: string, prefix?: ?string, book_no_from: int, book_no_to: int, issued_date: string, notes?: ?string}  $data
     */
    public function createLot(array $data, int $actorId): PassbookLot
    {
        $branchId = (int) $data['branch_id'];
        $lotNo = trim((string) $data['lot_no']);
        $prefix = isset($data['prefix']) && trim((string) $data['prefix']) !== ''
            ? trim((string) $data['prefix'])
            : null;
        $from = (int) $data['book_no_from'];
        $to = (int) $data['book_no_to'];

        if ($to < $from) {
            throw ValidationException::withMessages([
                'book_no_to' => ['শেষ বই নম্বর শুরুর বই নম্বরের চেয়ে ছোট হতে পারবে না।'],
            ]);
        }

        $totalBooks = ($to - $from) + 1;
        if ($totalBooks > 5000) {
            throw ValidationException::withMessages([
                'book_no_to' => ['একটি লটে সর্বোচ্চ ৫,০০০টি পাসবুক একসাথে এন্ট্রি করা যাবে।'],
            ]);
        }

        return DB::transaction(function () use ($branchId, $lotNo, $prefix, $from, $to, $totalBooks, $data, $actorId) {
            $duplicateLot = PassbookLot::query()
                ->where('branch_id', $branchId)
                ->where('lot_no', $lotNo)
                ->exists();

            if ($duplicateLot) {
                throw ValidationException::withMessages([
                    'lot_no' => ['এই শাখায় এই লট নম্বরটি ইতিমধ্যে রয়েছে।'],
                ]);
            }

            $codes = [];
            for ($num = $from; $num <= $to; $num++) {
                $codes[] = $this->formatBookCode($prefix, $num);
            }

            foreach (array_chunk($codes, 1000) as $chunk) {
                $existing = MemberPassbook::query()
                    ->whereIn('book_code', $chunk)
                    ->value('book_code');
                if ($existing) {
                    throw ValidationException::withMessages([
                        'book_no_from' => ["বই নম্বর {$existing} ইতিমধ্যে স্টকে রয়েছে। অনুগ্রহ করে ভিন্ন রেঞ্জ দিন।"],
                    ]);
                }
            }

            $lot = PassbookLot::create([
                'lot_no' => $lotNo,
                'branch_id' => $branchId,
                'prefix' => $prefix,
                'book_no_from' => $from,
                'book_no_to' => $to,
                'total_books' => $totalBooks,
                'issued_date' => $data['issued_date'],
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'created_by' => $actorId,
            ]);

            $now = now();
            $rows = [];
            for ($num = $from; $num <= $to; $num++) {
                $rows[] = [
                    'passbook_lot_id' => $lot->id,
                    'branch_id' => $branchId,
                    'book_number' => $num,
                    'book_code' => $this->formatBookCode($prefix, $num),
                    'status' => MemberPassbook::STATUS_IN_STOCK,
                    'fee_amount' => MemberPassbook::DEFAULT_FEE_AMOUNT,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                MemberPassbook::query()->insert($chunk);
            }

            return $lot->load('branch:id,name,code');
        });
    }

    public function formatBookCode(?string $prefix, int $bookNumber): string
    {
        return ($prefix !== null && $prefix !== '') ? "{$prefix}{$bookNumber}" : (string) $bookNumber;
    }

    public function findActivePassbookForMember(MemberAdmission $member): ?MemberPassbook
    {
        return MemberPassbook::query()
            ->with('lot:id,lot_no')
            ->whereIn('member_admission_id', $member->sisterAdmissionIds())
            ->where('status', MemberPassbook::STATUS_ISSUED)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->first();
    }

    public function getNextAvailablePassbook(int $branchId): ?MemberPassbook
    {
        return MemberPassbook::query()
            ->with('lot:id,lot_no')
            ->where('branch_id', $branchId)
            ->where('status', MemberPassbook::STATUS_IN_STOCK)
            ->orderBy('book_number')
            ->orderBy('id')
            ->first();
    }

    /**
     * Assign next available (or specific) passbook to a member.
     * When called standalone (outside loan disbursement), posts the 10 BDT Cash -> Passbook Fee journal entry.
     */
    public function assignPassbookToMember(
        MemberAdmission $member,
        int $actorId,
        ?int $loanApplicationId = null,
        ?int $specificPassbookId = null,
        bool $postStandaloneJournal = false,
        ?string $businessDate = null
    ): MemberPassbook {
        return DB::transaction(function () use (
            $member,
            $actorId,
            $loanApplicationId,
            $specificPassbookId,
            $postStandaloneJournal,
            $businessDate
        ) {
            $existing = $this->findActivePassbookForMember($member);
            if ($existing) {
                return $existing;
            }

            $query = MemberPassbook::query()
                ->where('branch_id', $member->branch_id)
                ->where('status', MemberPassbook::STATUS_IN_STOCK);

            if ($specificPassbookId) {
                $query->whereKey($specificPassbookId);
            } else {
                $query->orderBy('book_number')->orderBy('id');
            }

            $passbook = $query->lockForUpdate()->first();

            if (! $passbook) {
                throw ValidationException::withMessages([
                    'passbook' => ['এই শাখায় কোনো পাসবুক স্টক অবশিষ্ট নেই। অনুগ্রহ করে হেড অফিস থেকে পাসবুক স্টক সংগ্রহ করুন।'],
                ]);
            }

            $journalId = null;
            if ($postStandaloneJournal) {
                $branch = Branch::query()->find($member->branch_id);
                if ($branch?->accounting_enabled) {
                    $postDate = $businessDate ?: now('Asia/Dhaka')->toDateString();
                    $cashId = $this->defaults->resolveAccountId('cash_in_hand', null, null, (int) $member->branch_id);
                    $incomeId = $this->defaults->resolveAccountId('admission_fee_income', null, null, (int) $member->branch_id);

                    if (! $cashId || ! $incomeId) {
                        throw ValidationException::withMessages([
                            'passbook' => ['পাসবুক ফি পোস্ট করার জন্য Cash in Hand অথবা Admission & Passbook Fee (4020) লেজার সেট করা নেই।'],
                        ]);
                    }

                    $feePaisa = Money::toPaisa(number_format(MemberPassbook::DEFAULT_FEE_AMOUNT, 2, '.', ''));
                    $memberName = $member->applicant_name_bn ?: $member->applicant_name_en ?: $member->application_no;

                    $journal = $this->journals->postEntry(
                        (int) $member->branch_id,
                        $postDate,
                        "Member passbook issue ({$passbook->book_code}) - {$member->application_no} ({$memberName})",
                        [
                            ['ledger_account_id' => $cashId, 'debit_paisa' => $feePaisa, 'credit_paisa' => 0],
                            ['ledger_account_id' => $incomeId, 'debit_paisa' => 0, 'credit_paisa' => $feePaisa],
                        ],
                        "passbook-issue:{$passbook->id}",
                        $actorId
                    );
                    $journalId = $journal->id;
                }
            }

            $passbook->update([
                'member_admission_id' => $member->id,
                'loan_application_id' => $loanApplicationId,
                'status' => MemberPassbook::STATUS_ISSUED,
                'fee_amount' => MemberPassbook::DEFAULT_FEE_AMOUNT,
                'journal_entry_id' => $journalId,
                'issued_at' => now(),
                'issued_by' => $actorId,
            ]);

            return $passbook->fresh(['lot:id,lot_no']);
        });
    }

    public function markPassbookStatus(MemberPassbook $passbook, string $status, ?string $remarks = null): MemberPassbook
    {
        if (! in_array($status, [MemberPassbook::STATUS_DAMAGED, MemberPassbook::STATUS_LOST, MemberPassbook::STATUS_CLOSED], true)) {
            throw ValidationException::withMessages([
                'status' => ['অবৈধ পাসবুক স্ট্যাটাস।'],
            ]);
        }

        $passbook->update([
            'status' => $status,
            'remarks' => $remarks !== null ? trim($remarks) : $passbook->remarks,
        ]);

        return $passbook->fresh();
    }
}
