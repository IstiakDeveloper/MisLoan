<?php

namespace App\Services\Reports;

use App\Models\LoanAccount;
use App\Models\Samity;
use App\Models\SavingsAccount;
use App\Services\Accounting\PostingDefaults;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationalReports
{
    // The same field list drives input validation and the filter panel.
    public const CATALOG = [
        'weekly' => ['Weekly Collection Sheet', 'সাপ্তাহিক কালেকশন শিট', 'মাঠ ও আদায়', ['samity', 'officer', 'product']],
        'recovery' => ['Daily Recoverable and Recovery', 'দৈনিক আদায়যোগ্য ও আদায়', 'মাঠ ও আদায়', ['samity', 'officer', 'product', 'view']],
        'overdue' => ['Overdue Borrower List', 'বকেয়া ঋণগ্রহীতার তালিকা', 'মাঠ ও আদায়', ['samity', 'officer', 'product', 'age']],
        'transactions' => ['Daily Transaction Summary', 'দৈনিক লেনদেনের সারাংশ', 'দৈনিক হিসাব', ['samity', 'product', 'mode', 'kind', 'detail']],
        'daily-savings' => ['Daily Savings Collection', 'দৈনিক সঞ্চয় জমার বিস্তারিত', 'দৈনিক হিসাব', ['samity', 'product', 'mode', 'kind']],
        'cashbook' => ['Daily Cashbook', 'দৈনিক ক্যাশবুক', 'দৈনিক হিসাব', ['cash']],
        'loan-ledger' => ['Borrower Loan Ledger', 'সদস্যের ঋণ খতিয়ান', 'সদস্যের হিসাব', ['account', 'from']],
        'savings-ledger' => ['Member Savings Ledger', 'সদস্যের সঞ্চয় খতিয়ান', 'সদস্যের হিসাব', ['product', 'account', 'from']],
        'schedule' => ['Repayment Schedule', 'কিস্তি পরিশোধের সময়সূচি', 'সদস্যের হিসাব', ['account', 'unpaid']],
        'balances' => ['Loan and Savings Balance', 'ঋণ ও সঞ্চয়ের স্থিতি', 'শাখার স্থিতি', ['samity', 'product', 'view']],
    ];

    private const COLUMNS = [
        'member' => 'Member', 'code' => 'Member Code', 'account' => 'Account No.', 'date' => 'Date',
        'reference' => 'Reference', 'kind' => 'Trans. Type', 'mode' => 'Payment Mode', 'no' => 'Inst. No.',
        'principal' => 'Principal', 'charge' => 'Service Charge', 'due' => 'Recoverable', 'arrears' => 'Prior Overdue',
        'collected' => 'Against Today', 'left' => 'Uncollected', 'past' => 'Arrears Recovery', 'advance' => 'Advance',
        'reversed' => 'Reversal', 'waived' => 'Rebate', 'net' => 'Net Recovery', 'first' => 'First Unpaid Due',
        'days' => 'Days Overdue', 'overdue' => 'Overdue Amount', 'loanWrite' => 'Loan Collection', 'saveWrite' => 'Savings Deposit',
        'receipt' => 'Received', 'payment' => 'Paid', 'balance' => 'Balance', 'disbursed' => 'Disbursed',
        'deposit' => 'Deposit', 'withdraw' => 'Withdrawal', 'profit' => 'Interest', 'adjust' => 'Adjustment',
        'status' => 'Status', 'scheduled' => 'Scheduled', 'unpaidAmount' => 'Unpaid', 'loan' => 'Loan Principal Balance',
        'savings' => 'Savings Balance', 'group' => 'Group', 'count' => 'Transactions', 'amount' => 'Amount',
        'description' => 'Particulars', 'item' => 'Item Code', 'inst' => 'Install.', 'opening' => 'Opening Balance',
    ];

    private const MONEY = ['principal', 'charge', 'due', 'arrears', 'collected', 'left', 'past', 'advance', 'reversed', 'waived', 'net', 'overdue', 'receipt', 'payment', 'balance', 'disbursed', 'deposit', 'withdraw', 'profit', 'adjust', 'scheduled', 'unpaidAmount', 'loan', 'savings', 'amount', 'inst', 'opening'];

    public function generate(string $type, int $branch, array $f): array
    {
        $samities = Samity::where('branch_id', $branch)->get(['id', 'samity_code', 'samity_name'])
            ->mapWithKeys(fn ($samity) => [$samity->id => trim($samity->samity_code.' '.$samity->samity_name)]);
        $summary = [];
        $columns = match ($type) {
            'weekly' => 'code member account arrears due loanWrite saveWrite',
            'recovery' => ($f['view'] ?? 'member') === 'member' ? 'code member account due past collected left advance reversed waived net' : 'group due past collected left advance reversed waived net',
            'overdue' => 'code member account first days overdue',
            'transactions' => ! empty($f['detail']) ? 'code account reference kind mode principal charge amount' : 'kind mode count principal charge amount',
            'cashbook' => 'reference description receipt payment balance',
            'loan-ledger' => 'date reference kind disbursed principal charge waived balance',
            'savings-ledger' => 'date reference kind deposit withdraw profit adjust balance',
            'schedule' => 'no date principal charge scheduled unpaidAmount status',
            'balances' => ($f['view'] ?? 'member') === 'member' ? 'code member loan savings' : 'group loan savings',
            'daily-savings' => 'code item account deposit inst withdraw profit balance kind date',
        };
        $keys = explode(' ', $columns);
        $labels = array_replace(array_flip($keys), array_intersect_key(self::COLUMNS, array_flip($keys)));
        if ($type === 'daily-savings') {
            $labels = array_replace($labels, ['code' => 'Loanee Code', 'account' => 'No of Account', 'withdraw' => 'W.Drawal', 'profit' => 'B.Interest', 'date' => 'Instt. Date']);
        }
        if ($type === 'loan-ledger') {
            $labels['balance'] = 'Principal Balance';
        }
        $money = array_values(array_intersect($keys, self::MONEY));
        $sum = array_diff($money, ['balance', 'inst']);
        if ($type === 'daily-savings') {
            $sum[] = 'balance'; // One end-of-day balance per included account.
        }
        if ($type === 'transactions' && empty($f['detail'])) {
            $sum[] = 'count';
        }
        // Different transaction kinds have different directions. Never add disbursements to receipts.
        if ($type === 'transactions') {
            $sum = array_diff($sum, ['amount', 'principal', 'charge']);
        }
        $table = new ReportTable($labels, $money, $sum);
        if ($type === 'cashbook') {
            $this->cashbook($branch, $f, $table);

            return $table->finish();
        }
        $end = $type === 'weekly' ? CarbonImmutable::parse($f['date'])->addDays(6)->toDateString() : $f['date'];
        $families = match ($type) {
            'balances', 'transactions' => ['loan', 'savings'],
            'savings-ledger','daily-savings' => ['savings'],
            default => ['loan'],
        };
        foreach ($families as $family) {
            [$productFamily, $productId] = array_pad(explode('-', $f['product'] ?? ''), 2, null);
            if ($productId && $productFamily !== $family) {
                continue;
            }
            $loan = $family === 'loan';
            $query = $loan ? LoanAccount::query() : SavingsAccount::query();
            $relations = ['memberAdmission:id,application_no,applicant_name_en,applicant_name_bn', $loan ? 'loanProduct' : 'savingsProduct'];
            $relations['transactions'] = fn ($q) => $q->where('branch_id', $branch)
                ->when($type === 'transactions', fn ($q) => $q->where('business_date', $end))
                ->when($loan && $type !== 'transactions', fn ($q) => $q->where('business_date', '<=', $end))
                ->when(! $loan && $type !== 'transactions', fn ($q) => $q->where('business_date', '>=', $f['from'] ?? $end))
                ->reorder('business_date')->orderBy('id');
            if ($loan && in_array($type, ['weekly', 'recovery', 'overdue', 'schedule'], true)) {
                $relations[] = 'installments';
            }
            if ($type === 'daily-savings') {
                $relations[] = 'savingsApplication:id,monthly_installment';
            }
            $query->where('branch_id', $branch)
                ->when(in_array($type, ['transactions', 'daily-savings'], true), fn ($q) => $q->whereHas('transactions', fn ($tx) => $tx->where('branch_id', $branch)->where('business_date', $end)))
                ->where($loan ? 'disbursed_date' : 'opened_date', '<=', $end)
                ->when($f['account'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->when($f['samity'] ?? null, fn ($q, $id) => $q->where('samity_id', $id))
                ->when($productId, fn ($q, $id) => $q->where($family.'_product_id', $id))
                ->when($f['officer'] ?? null, fn ($q, $id) => $q->whereHas('memberAdmission', fn ($q) => $q->where('branch_id', $branch)->assignedToOfficer($id)))
                ->with($relations)->chunkById(150, function ($accounts) use ($type, $loan, $f, $end, $table, $samities, &$summary) {
                    foreach ($accounts as $a) {
                        $m = $a->memberAdmission;
                        $base = ['code' => $m?->application_no, 'member' => $m?->applicant_name_en ?: $m?->applicant_name_bn, 'account' => $a->account_no];
                        $samity = $samities[$a->samity_id] ?? 'Unassigned';
                        $product = $loan ? $a->loanProduct : $a->savingsProduct;
                        $productLabel = trim($product?->product_code.' '.$product?->product_name);
                        if ($type === 'transactions') {
                            $this->transactions($a, $loan, $f, $base, $table, $summary);
                        } elseif ($type === 'balances' || $type === 'recovery' && ($f['view'] ?? 'member') !== 'member') {
                            $values = $type === 'recovery' ? $this->loanDues($a, $f['date'], $end) : [
                                'loan' => $loan ? $this->loanBalance($a) : 0,
                                'savings' => $loan ? 0 : $this->savingsBalance($a, $end),
                            ];
                            $key = match ($f['view'] ?? 'member') {
                                'branch' => 'Branch total',
                                'samity' => $samity,
                                default => (string) $a->member_admission_id,
                            };
                            $this->accumulate($summary, $key, ($base + ['group' => $key]), $values);
                        } elseif ($loan) {
                            $this->loanRows($type, $a, $f, $end, $base, $samity, $productLabel, $table);
                        } else {
                            $this->savingsRows($type, $a, $f, $base, $samity, $productLabel, $table);
                        }
                    }
                });
        }
        foreach ($summary as $row) {
            $table->add($row);
        }

        return $table->finish();
    }

    private function accumulate(array &$summary, string $key, array $labels, array $values): void
    {
        $summary[$key] ??= $labels;
        foreach ($values as $field => $value) {
            $summary[$key][$field] = ($summary[$key][$field] ?? 0) + $value;
        }
    }

    private function loanBalance(LoanAccount $a): int
    {
        $balance = $a->principal_paisa;
        foreach ($a->transactions as $t) {
            if ($t->kind !== 'disbursement') {
                $balance -= $t->principal_paisa * ($t->kind === 'reversal' ? -1 : 1);
            }
        }

        return $balance;
    }

    /** Reconstruct FIFO settlement from dated receipts, including early payoff and corrections. */
    private function loanDues(LoanAccount $a, string $date, string $end, ?int &$settled = null): array
    {
        $prior = $scheduled = 0;
        foreach ($a->installments as $i) {
            $day = $i->due_date->toDateString();
            $value = $i->principal_due_paisa + $i->service_charge_due_paisa;
            if ($day < $date) {
                $prior += $value;
            } elseif ($day <= $end) {
                $scheduled += $value;
            }
        }
        $paid = $before = $past = $collected = $advance = $reversed = $waived = 0;
        foreach ($a->transactions as $t) {
            $day = $t->business_date->toDateString();
            if ($day > $date || $t->kind === 'disbursement') {
                continue;
            }
            $receipt = $t->total_paisa;
            $change = $t->kind === 'reversal' ? -$receipt : $receipt;
            $rebate = $t->kind === 'rebate' ? max(0, $a->principal_paisa + $a->service_charge_paisa - $paid - $receipt) : 0;
            if ($day < $date) {
                $before += $change + $rebate;
            } elseif ($change < 0) {
                $reversed -= $change;
            } else {
                $old = min($change, max(0, $prior - $paid));
                $today = min($change - $old, max(0, $prior + $scheduled - max($prior, $paid)));
                $past += $old;
                $collected += $today;
                $advance += $change - $old - $today;
                $waived += $rebate;
            }
            $paid += $change + $rebate;
        }
        $settled = $paid;
        $due = min($scheduled, max(0, $prior + $scheduled - $before));

        return compact('due', 'past', 'collected', 'advance', 'reversed', 'waived') + [
            'left' => min($scheduled, max(0, $prior + $scheduled - $paid)),
            'arrears' => max(0, $prior - $before),
            'net' => $past + $collected + $advance - $reversed,
        ];
    }

    private function loanRows(string $type, LoanAccount $a, array $f, string $end, array $base, string $samity, string $product, ReportTable $table): void
    {
        if ($type === 'loan-ledger') {
            $balance = $a->transactions->contains('kind', 'disbursement') ? 0 : $a->principal_paisa;
            $remainingCharge = $a->service_charge_paisa;
            $lines = [];
            foreach ($a->transactions as $t) {
                $disbursed = $t->kind === 'disbursement' ? $t->principal_paisa : 0;
                $sign = $t->kind === 'reversal' ? -1 : 1;
                $principal = $disbursed ? 0 : $sign * $t->principal_paisa;
                $charge = $sign * $t->service_charge_paisa;
                $waived = $t->kind === 'rebate' ? max(0, $remainingCharge - $charge) : 0;
                $remainingCharge -= $charge + $waived;
                $balance += $disbursed - $principal;
                if ($t->business_date->toDateString() >= $f['from']) {
                    $lines[] = ['date' => $t->business_date->toDateString(), 'reference' => $t->reference, 'kind' => $t->kind,
                        'disbursed' => $disbursed, 'principal' => $principal, 'charge' => $charge, 'waived' => $waived, 'balance' => $balance];
                }
            }
            $opening = $lines ? $lines[0]['balance'] - $lines[0]['disbursed'] + $lines[0]['principal'] : $balance;
            $table->add(['date' => max($f['from'], $a->disbursed_date->toDateString()), 'kind' => 'Opening balance', 'balance' => $opening]);
            foreach ($lines as $line) {
                $table->add($line);
            }
            $table->add(['date' => $end, 'kind' => 'Closing balance', 'balance' => $balance]);

            return;
        }
        $values = $this->loanDues($a, $f['date'], $end, $settled);
        if (in_array($type, ['weekly', 'recovery'], true)) {
            if ($values['due'] || $values['net'] || $values['reversed'] || ($type === 'weekly' && $values['arrears'])) {
                $table->add($base + $values, $samity, $product);
            }

            return;
        }
        $first = null;
        $overdue = 0;
        foreach ($a->installments as $i) {
            $scheduled = $i->principal_due_paisa + $i->service_charge_due_paisa;
            $unpaid = max(0, $scheduled - $settled);
            $settled = max(0, $settled - $scheduled);
            $date = $i->due_date->toDateString();
            if ($unpaid && $date <= $end) {
                $first ??= $date;
                $overdue += $unpaid;
            }
            if ($type === 'schedule' && (empty($f['unpaid']) || $unpaid)) {
                $table->add(['no' => $i->installment_no, 'date' => $date, 'principal' => $i->principal_due_paisa, 'charge' => $i->service_charge_due_paisa,
                    'scheduled' => $scheduled, 'unpaidAmount' => $unpaid, 'status' => $unpaid === 0 ? 'Paid' : ($unpaid < $scheduled ? 'Partial' : 'Unpaid')]);
            }
        }
        if ($type === 'overdue' && $first) {
            $days = (int) CarbonImmutable::parse($first)->diffInDays(CarbonImmutable::parse($end));
            [$min, $max] = array_pad(explode('-', $f['age'] ?? '0-'), 2, '');
            if ($days >= (int) $min && ($max === '' || $days <= (int) $max)) {
                $table->add($base + compact('first', 'days', 'overdue'), $samity, $product);
            }
        }
    }

    private function savingsDelta($t): int
    {
        return $t->kind === 'withdrawal' ? -$t->amount_paisa : $t->amount_paisa;
    }

    private function savingsBalance(SavingsAccount $a, string $date): int
    {
        // Rolling back later transactions also preserves imported opening balances.
        return $a->balance_paisa - $a->transactions->filter(fn ($t) => $t->business_date->toDateString() > $date)->sum(fn ($t) => $this->savingsDelta($t));
    }

    private function savingsRows(string $type, SavingsAccount $a, array $f, array $base, string $samity, string $product, ReportTable $table): void
    {
        $date = $f['date'];
        $endBalance = $this->savingsBalance($a, $date);
        $from = $f['from'] ?? $date;
        $entries = $a->transactions->filter(fn ($t) => $t->business_date->toDateString() >= $from && $t->business_date->toDateString() <= $date);
        $balance = $endBalance - $entries->sum(fn ($t) => $this->savingsDelta($t));
        $totals = ['deposit' => 0, 'withdraw' => 0, 'profit' => 0, 'adjust' => 0];
        $kinds = [];
        if ($type === 'savings-ledger') {
            $table->add(['date' => max($from, $a->opened_date->toDateString()), 'kind' => 'Opening balance', 'balance' => $balance]);
        }
        foreach ($entries as $t) {
            $balance += $this->savingsDelta($t);
            if (! $this->matchesTransaction($t, $f)) {
                continue;
            }
            $field = match ($t->kind) {
                'withdrawal' => 'withdraw','deposit' => 'deposit','profit' => 'profit',default => 'adjust'
            };
            $totals[$field] += $t->amount_paisa;
            $kinds[$t->kind] = true;
            if ($type === 'savings-ledger') {
                $table->add(['date' => $t->business_date->toDateString(), 'reference' => $t->reference, 'kind' => $t->kind, $field => $t->amount_paisa, 'balance' => $balance]);
            }
        }
        if ($type === 'savings-ledger') {
            $table->add(['date' => $date, 'kind' => 'Closing balance', 'balance' => $balance]);
        } elseif ($kinds) {
            $inst = $a->savingsApplication?->monthly_installment ?? $a->savingsProduct?->monthly_installment;
            $table->add($base + $totals + ['item' => $a->savingsProduct?->product_code, 'inst' => $inst === null ? null : (int) round((float) $inst * 100),
                'balance' => $endBalance, 'kind' => implode(', ', array_keys($kinds)), 'date' => $date], $samity, $product);
        }
    }

    private function matchesTransaction($t, array $f): bool
    {
        return (empty($f['kind']) || $t->kind === $f['kind']) && (empty($f['mode']) || $t->payment_mode === $f['mode']);
    }

    private function transactions($a, bool $loan, array $f, array $base, ReportTable $table, array &$summary): void
    {
        foreach ($a->transactions as $t) {
            if ($t->business_date->toDateString() !== $f['date'] || ! $this->matchesTransaction($t, $f)) {
                continue;
            }
            $kind = ($loan ? 'Loan ' : 'Savings ').$t->kind;
            $labels = ['kind' => $kind, 'mode' => $t->payment_mode];
            $values = ['count' => 1, 'principal' => $loan ? $t->principal_paisa : 0, 'charge' => $loan ? $t->service_charge_paisa : 0,
                'amount' => $loan ? $t->total_paisa : $t->amount_paisa];
            if (! empty($f['detail'])) {
                $table->add($base + $labels + $values + ['reference' => $t->reference]);
            } else {
                $this->accumulate($summary, $kind.'|'.$t->payment_mode, $labels, $values);
            }
        }
    }

    private function cashbook(int $branch, array $f, ReportTable $table): void
    {
        $ids = $this->cashAccounts($branch);
        if (! $ids) {
            throw ValidationException::withMessages(['cash' => 'Configure a cash-in-hand posting account for this branch.']);
        }
        $query = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.branch_id', $branch)->whereIn('l.ledger_account_id', empty($f['cash']) ? $ids : [(int) $f['cash']]);
        $opening = (clone $query)->where('j.business_date', '<', $f['date'])
            ->selectRaw('SUM(l.debit_paisa) AS received, SUM(l.credit_paisa) AS paid')->first();
        $balance = (int) $opening->received - (int) $opening->paid;
        $table->add(['description' => 'Opening balance', 'balance' => $balance]);
        foreach ($query->where('j.business_date', $f['date'])->orderBy('j.id')->orderBy('l.id')->get(['j.reference', 'j.description', 'l.debit_paisa', 'l.credit_paisa']) as $r) {
            $balance += $r->debit_paisa - $r->credit_paisa;
            $table->add(['reference' => $r->reference, 'description' => $r->description, 'receipt' => (int) $r->debit_paisa, 'payment' => (int) $r->credit_paisa, 'balance' => $balance]);
        }
        $table->add(['description' => 'Closing balance', 'balance' => $balance]);
    }

    public function cashAccounts(int $branch): array
    {
        $mapping = app(PostingDefaults::class);

        return array_values(array_unique(array_filter([$mapping->resolveAccountId('cash_in_hand', branchId: $branch), $mapping->resolveAccountId('cash_in_hand')])));
    }
}
