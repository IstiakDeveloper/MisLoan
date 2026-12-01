<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Area;
use App\Models\Branch;
use App\Models\BranchBankAccount;
use App\Models\GlPostingDefault;
use App\Models\LedgerAccount;
use App\Models\LoanProduct;
use App\Models\MemberAdmission;
use App\Models\Role;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Models\Zone;
use App\Services\Accounting\FinancialReportsService;
use App\Services\Accounting\PostingDefaults;
use App\Services\AccountingPeriodService;
use App\Services\Cash\CashDesk;
use App\Services\Loans\LoanLedgerService;
use App\Services\Reports\OperationalReports;
use App\Services\Reports\ReportExport;
use App\Services\Savings\SavingsLedgerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    Schema::create('zones', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('areas', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('zone_id')->nullable();
        $table->string('name');
        $table->string('code')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('branches', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('area_id')->nullable();
        $table->string('name');
        $table->string('code')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('display_name')->nullable();
        $table->text('permissions')->nullable();
        $table->timestamps();
    });
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('username')->nullable();
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->unsignedBigInteger('role_id')->nullable();
        $table->unsignedBigInteger('branch_id')->nullable();
        $table->unsignedBigInteger('area_id')->nullable();
        $table->unsignedBigInteger('zone_id')->nullable();
        $table->boolean('has_all_access')->default(false);
        $table->boolean('is_active')->default(true);
        $table->boolean('is_blocked')->default(false);
        $table->string('account_type')->default('staff');
        $table->rememberToken();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('samities', function (Blueprint $table) {
        $table->id();
        $table->string('samity_code')->nullable();
        $table->unsignedBigInteger('branch_id');
        $table->string('samity_name');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('member_admissions', function (Blueprint $table) {
        $table->id();
        $table->string('application_no')->nullable();
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('samity_id')->nullable();
        $table->string('applicant_name_bn')->nullable();
        $table->string('applicant_name_en')->nullable();
        $table->string('member_code')->nullable();
        $table->string('status')->default('approved');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('loan_products', function (Blueprint $table) {
        $table->id();
        $table->string('product_name');
        $table->string('product_code')->nullable();
        $table->timestamps();
    });
    Schema::create('savings_products', function (Blueprint $table) {
        $table->id();
        $table->string('product_name');
        $table->string('product_code')->nullable();
        $table->timestamps();
    });
    Schema::create('loan_applications', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('status')->default('draft');
        $table->decimal('disbursed_amount', 15, 2)->default(0);
        $table->timestamp('disbursed_at')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('savings_applications', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('status')->default('draft');
        $table->timestamps();
    });

    (require database_path('migrations/2026_11_25_181000_create_accounting_period_tables.php'))->up();
    (require database_path('migrations/2026_11_25_184000_make_period_reopen_logs_branch_nullable.php'))->up();
    (require database_path('migrations/2026_11_25_190000_create_accounting_core_tables.php'))->up();
    (require database_path('migrations/2026_11_25_200000_create_cash_desk_tables.php'))->up();
    (require database_path('migrations/2026_11_25_210000_create_loan_subledger_tables.php'))->up();
    (require database_path('migrations/2026_11_25_220000_create_savings_subledger_tables.php'))->up();
    (require database_path('migrations/2026_11_28_110000_create_branch_bank_accounts_and_disbursement_tracking.php'))->up();
});

function setupFullMfiContext(): array
{
    $hoRole = Role::create(['name' => Role::HEAD_OFFICE, 'display_name' => 'Head Office', 'permissions' => []]);
    $bmRole = Role::create(['name' => Role::BRANCH_MANAGER, 'display_name' => 'Branch Manager', 'permissions' => []]);
    $buRole = Role::create(['name' => Role::BRANCH_USER, 'display_name' => 'Branch User', 'permissions' => []]);

    $zone = Zone::create(['name' => 'Zone 1', 'code' => 'Z1']);
    $area = Area::create(['zone_id' => $zone->id, 'name' => 'Area 1', 'code' => 'A1']);
    $branch = Branch::create(['area_id' => $area->id, 'name' => 'Branch 1', 'code' => 'B001', 'is_active' => true]);

    $ho = User::factory()->create(['role_id' => $hoRole->id, 'has_all_access' => true, 'is_active' => true]);
    $maker = User::factory()->create(['role_id' => $buRole->id, 'branch_id' => $branch->id, 'is_active' => true]);
    $checker = User::factory()->create(['role_id' => $bmRole->id, 'branch_id' => $branch->id, 'is_active' => true]);

    $member = MemberAdmission::create(['application_no' => 'APP-001', 'branch_id' => $branch->id, 'applicant_name_en' => 'Rahim', 'member_code' => 'M001', 'status' => 'approved']);
    $loanProduct = LoanProduct::create(['product_name' => 'Jagoron', 'product_code' => 'JAG']);
    $savingsProduct = SavingsProduct::create(['product_name' => 'General Savings', 'product_code' => 'GS']);

    $periods = app(AccountingPeriodService::class);
    $fy = $periods->openFinancialYear(2026, $ho->id);
    $periods->setBranchDayInitial($fy->id, $branch->id, '2026-11-25', $ho->id);
    $periods->startWorkProcess($branch->id, '2026-11-25', $maker->id);

    app(PostingDefaults::class)->seedStandardChartOfAccounts($ho->id);

    return compact('ho', 'maker', 'checker', 'branch', 'member', 'loanProduct', 'savingsProduct');
}

it('reconciles the operational reports across business dates and exports the preview figures', function () {
    ['branch' => $branch, 'member' => $member, 'loanProduct' => $loanProduct, 'savingsProduct' => $product, 'maker' => $maker] = setupFullMfiContext();
    $date = '2026-11-25';
    $loans = app(LoanLedgerService::class);
    $savings = app(SavingsLedgerService::class);
    $account = $loans->createAndDisburse($branch->id, $member->id, $loanProduct->id, 100000, 0, 2, 'flat', 'weekly', $date, $date, 'cash', $maker->id);
    $loans->collect($account->id, $date, 30000, 'cash', 'report-loan', $maker->id);
    $sv = $savings->openAccount($branch->id, $member->id, $product->id, 0, $date, $maker->id);
    $sv->update(['balance_paisa' => 5000]); // Imported opening balance.
    $savings->deposit($sv->id, $date, 12345, 'cash', 'report-saving', $maker->id);
    $svc = app(OperationalReports::class);
    $data = [];
    foreach (array_keys(OperationalReports::CATALOG) as $type) {
        $filters = ['date' => $date];
        if (in_array($type, ['savings-ledger', 'loan-ledger', 'schedule'], true)) {
            $filters += ['account' => $type === 'savings-ledger' ? $sv->id : $account->id, 'from' => $date];
        }
        $r = $svc->generate($type, $branch->id, $filters);
        $data[$type] = collect($r['rows'])->where('kind', 'data')->pluck('values')->values();
        expect($data[$type])->not->toBeEmpty();
    }
    expect($data['recovery'][0])->toMatchArray(['due' => 50000, 'collected' => 30000, 'left' => 20000])
        ->and($data['overdue'][0]['overdue'])->toBe(20000)
        ->and($data['schedule'][0]['unpaidAmount'])->toBe(20000)
        ->and($data['cashbook']->last()['balance'])->toBe(-57655)
        ->and($data['savings-ledger']->first()['balance'])->toBe(5000)
        ->and($data['balances'][0])->toMatchArray(['loan' => 70000, 'savings' => 17345]);
    $report = $svc->generate('daily-savings', $branch->id, ['date' => $date]) + [
        'title' => 'Daily Savings Collection', 'office' => 'B001', 'organization' => 'MOUSUMI', 'period' => $date, 'printed' => $date,
        'metadata' => ['Samity' => 'পরীক্ষা'], 'filename' => 'daily-savings',
    ];
    $export = app(ReportExport::class);
    expect($export->response($report, 'preview')->getContent())->toContain('123.45', '173.45', 'Product-wise Sub Total');
    expect($export->response($report, 'pdf')->getContent())->toStartWith('%PDF-');
    ob_start();
    try {
        $export->response($report, 'excel')->sendContent();
        $bytes = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $file = tempnam(sys_get_temp_dir(), 'report');
    try {
        file_put_contents($file, $bytes);
        $sheet = IOFactory::load($file)->getActiveSheet();
        $entries = collect($sheet->toArray(null, false, false))->first(fn ($row) => ($row[2] ?? null) === $sv->account_no);
        expect($entries[3])->toBe(123.45)->and($entries[7])->toBe(173.45)->and($entries[9])->toBeNumeric();
    } finally {
        unlink($file);
    }
    // A later posting must not change a reprint of the previous day.
    $periods = app(AccountingPeriodService::class);
    $periods->completeWorkProcess($branch->id, $date, null, $maker->id);
    $periods->startWorkProcess($branch->id, '2026-11-26', $maker->id);
    $savings->withdraw($sv->id, '2026-11-26', 10000, 'cash', 'report-later', $maker->id);
    $loans->collect($account->id, '2026-11-26', 10000, 'cash', 'report-later-loan', $maker->id);
    $historical = $svc->generate('balances', $branch->id, ['date' => $date]);
    expect(collect($historical['rows'])->firstWhere('kind', 'data')['values'])->toMatchArray(['loan' => 70000, 'savings' => 17345]);
});

it('serves one private report snapshot for preview print and downloads', function () {
    ['branch' => $branch,'maker' => $maker,'checker' => $checker,'member' => $member,'savingsProduct' => $product] = setupFullMfiContext();
    Schema::create('settings', function (Blueprint $table) {
        $table->id();
        $table->string('key');
        $table->string('value')->nullable();
    });
    $savings = app(SavingsLedgerService::class);
    $account = $savings->openAccount($branch->id, $member->id, $product->id, 0, '2026-11-25', $maker->id);
    $savings->deposit($account->id, '2026-11-25', 12345, 'cash', 'snapshot-original', $maker->id);
    // Shared navigation queries unrelated workflow tables outside this accounting fixture.
    $this->withoutMiddleware(HandleInertiaRequests::class);
    $this->actingAs($maker);
    $page = $this->get('/report-center?report=daily-savings&run=1', ['X-Inertia' => 'true'])
        ->assertOk()->assertJsonPath('component', 'Reports/Center')->assertJsonPath('props.filters.date', '2026-11-25');
    $url = '/report-center/'.$page->json('props.token').'/';
    $savings->deposit($account->id, '2026-11-25', 10000, 'cash', 'snapshot-subsequent', $maker->id);
    $this->get($url.'preview')->assertOk()->assertSee('123.45')->assertDontSee('223.45');
    $this->get($url.'pdf')->assertDownload('daily-savings-B001-2026-11-25.pdf');
    $this->get($url.'excel')->assertDownload('daily-savings-B001-2026-11-25.xlsx');
    $this->getJson('/report-center/accounts?family=savings&q='.$account->account_no)->assertOk()->assertJsonPath('0.id', $account->id);
    $this->getJson('/report-center/accounts?family=savings&branch_id=9999')->assertForbidden();
    $this->actingAs($checker)->get($url.'pdf')->assertGone();
});

it('enforces cash desk session reconciliation before day close', function () {
    ['maker' => $maker, 'checker' => $checker, 'branch' => $branch] = setupFullMfiContext();
    $cashDesk = app(CashDesk::class);
    $periods = app(AccountingPeriodService::class);

    $session = $cashDesk->openSession($branch->id, '2026-11-25', 100_000, $maker->id);

    // Day close blocked while cash session is open
    expect(fn () => $periods->completeWorkProcess($branch->id, '2026-11-25', null, $checker->id))
        ->toThrow(ValidationException::class);

    $cashDesk->submitSession($session->id, 100_000, 'Exact count', $maker->id);
    $approved = $cashDesk->reviewSession($session->id, true, 'Verified', $checker->id);
    expect($approved->status)->toBe('approved');

    // Now Day Close succeeds
    $closed = $periods->completeWorkProcess($branch->id, '2026-11-25', null, $checker->id);
    expect($closed->status)->toBe('closed');
});

it('handles loan disbursement, schedule, collection, correction, and savings ledger with balanced gl', function () {
    ['ho' => $ho, 'maker' => $maker, 'checker' => $checker, 'branch' => $branch, 'member' => $member, 'loanProduct' => $loanProduct, 'savingsProduct' => $savingsProduct] = setupFullMfiContext();

    $loanLedger = app(LoanLedgerService::class);
    $savingsLedger = app(SavingsLedgerService::class);
    $reports = app(FinancialReportsService::class);
    $periods = app(AccountingPeriodService::class);

    // 1. Disburse 10,000.00 BDT loan (10 installments, 10% flat)
    $loanAcc = $loanLedger->createAndDisburse(
        $branch->id,
        $member->id,
        $loanProduct->id,
        1_000_000,
        10.0,
        10,
        'flat',
        'weekly',
        '2026-11-25',
        '2026-12-02',
        'cash',
        $maker->id
    );
    expect($loanAcc->installments)->toHaveCount(10);

    // 2. Collect 200.00 BDT
    $tx = $loanLedger->collect($loanAcc->id, '2026-11-25', 20_000, 'cash', 'col-1', $maker->id);
    expect($tx->total_paisa)->toBe(20_000);

    // 3. Request & approve correction (Maker-Checker)
    $corr = $loanLedger->requestCorrection($tx->id, 'Wrong amount', $maker->id);
    $loanLedger->reviewCorrection($corr->id, true, '2026-11-25', 'Approved', $checker->id);
    expect($loanAcc->fresh()->principal_paid_paisa)->toBe(0);

    // 4. Savings account: open, deposit 500.00, place hold 200.00, withdraw 400.00 fails, withdraw 200.00 succeeds
    $svAcc = $savingsLedger->openAccount($branch->id, $member->id, $savingsProduct->id, 6.0, '2026-11-25', $maker->id);
    $savingsLedger->deposit($svAcc->id, '2026-11-25', 50_000, 'cash', 'sv-dep-1', $maker->id);
    $savingsLedger->placeHold($svAcc->id, 20_000, 'Loan lien', $maker->id);

    expect(fn () => $savingsLedger->withdraw($svAcc->id, '2026-11-25', 40_000, 'cash', 'sv-wd-fail', $maker->id))
        ->toThrow(ValidationException::class);

    $savingsLedger->withdraw($svAcc->id, '2026-11-25', 20_000, 'cash', 'sv-wd-ok', $maker->id);
    expect($svAcc->fresh()->balance_paisa)->toBe(30_000);

    // 5. Financial reports & LLP & Integrity command
    $llp = $periods->runLlpVoucherProcess($branch->id, '2026-11-25', $ho->id);
    expect($llp->llp_summary['active_loans'])->toBe(1);

    $tb = $reports->trialBalance($branch->id, '2026-11-01', '2026-11-30');
    $sumDr = array_sum(array_column($tb, 'debit_paisa'));
    $sumCr = array_sum(array_column($tb, 'credit_paisa'));
    expect($sumDr)->toBe($sumCr)->and($sumDr)->toBeGreaterThan(0);

    $exitCode = Artisan::call('finance:check-ledgers');
    expect($exitCode)->toBe(0);
});

it('disburses from branch-specific bank account and resolves branch gl posting overrides', function () {
    ['branch' => $branch, 'member' => $member, 'loanProduct' => $loanProduct, 'maker' => $maker, 'ho' => $ho] = setupFullMfiContext();

    $loanLedger = app(LoanLedgerService::class);
    $defaults = app(PostingDefaults::class);

    $bankLedger = LedgerAccount::create([
        'code' => '1020-B1-1',
        'name' => 'Sonali Bank (Branch 1)',
        'type' => LedgerAccount::TYPE_ASSET,
        'is_active' => true,
    ]);

    $branchBank = BranchBankAccount::create([
        'branch_id' => $branch->id,
        'ledger_account_id' => $bankLedger->id,
        'bank_name' => 'Sonali Bank PLC',
        'branch_name' => 'Mirpur Branch',
        'account_number' => '0011223344',
        'is_default' => true,
        'is_active' => true,
        'created_by' => $ho->id,
    ]);

    $branchCashLedger = LedgerAccount::create([
        'code' => '1010-B1',
        'name' => 'Cash in Hand (Branch 1)',
        'type' => LedgerAccount::TYPE_ASSET,
        'is_active' => true,
    ]);
    $defaults->setDefault(GlPostingDefault::SCOPE_BRANCH, $branch->id, 'cash_in_hand', $branchCashLedger->id, $ho->id);

    expect($defaults->resolveAccountId('cash_in_hand', null, null, $branch->id))->toBe($branchCashLedger->id);

    $bankLoan = $loanLedger->createAndDisburse(
        $branch->id,
        $member->id,
        $loanProduct->id,
        500_000,
        20.0,
        10,
        'flat',
        'weekly',
        '2026-11-25',
        '2026-12-02',
        'bank',
        $maker->id,
        null,
        $branchBank->id,
        'CHQ-9988'
    );

    $bankTx = $bankLoan->transactions()->first();
    expect($bankTx->payment_mode)->toBe('bank')
        ->and($bankTx->branch_bank_account_id)->toBe($branchBank->id)
        ->and($bankTx->bank_reference)->toBe('CHQ-9988');

    $bankCreditLine = $bankTx->journalEntry->lines()->where('credit_paisa', '>', 0)->first();
    expect($bankCreditLine->ledger_account_id)->toBe($bankLedger->id);

    $cashLoan = $loanLedger->createAndDisburse(
        $branch->id,
        $member->id,
        $loanProduct->id,
        300_000,
        20.0,
        10,
        'flat',
        'weekly',
        '2026-11-25',
        '2026-12-02',
        'cash',
        $maker->id
    );

    $cashTx = $cashLoan->transactions()->first();
    $cashCreditLine = $cashTx->journalEntry->lines()->where('credit_paisa', '>', 0)->first();
    expect($cashTx->payment_mode)->toBe('cash')
        ->and($cashTx->branch_bank_account_id)->toBeNull()
        ->and($cashCreditLine->ledger_account_id)->toBe($branchCashLedger->id);
});
