<?php

use App\Models\Branch;
use App\Models\BranchAccountingPeriod;
use App\Models\JournalEntry;
use App\Models\LoanAccount;
use App\Models\LoanApplication;
use App\Models\LoanProduct;
use App\Models\MemberAdmission;
use App\Models\Role;
use App\Models\Samity;
use App\Models\User;
use App\Services\Accounting\PostingDefaults;
use App\Services\AccountingPeriodService;
use App\Services\Loans\LoanDisbursementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('display_name')->nullable();
        $table->text('permissions')->nullable();
        $table->timestamps();
    });
    Schema::create('branches', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('area_id')->nullable();
        $table->string('name');
        $table->string('code')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('accounting_enabled')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password')->nullable();
        $table->unsignedBigInteger('role_id')->nullable();
        $table->unsignedBigInteger('branch_id')->nullable();
        $table->boolean('has_all_access')->default(false);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('samities', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('samity_code')->nullable();
        $table->string('samity_name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('member_admissions', function (Blueprint $table) {
        $table->id();
        $table->string('application_no');
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('samity_id')->nullable();
        $table->string('applicant_name_en')->nullable();
        $table->string('applicant_name_bn')->nullable();
        $table->string('status')->default('approved');
        $table->timestamps();
    });
    Schema::create('loan_products', function (Blueprint $table) {
        $table->id();
        $table->string('product_name');
        $table->string('product_code')->nullable();
        $table->decimal('interest_rate', 8, 2)->default(20);
        $table->decimal('service_charge', 8, 2)->default(20);
        $table->string('installment_type')->default('weekly');
        $table->string('interest_calculation_type')->default('flat');
        $table->integer('number_of_installments')->default(10);
        $table->integer('duration_months')->default(12);
        $table->decimal('max_amount', 15, 2)->default(500000);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('loan_applications', function (Blueprint $table) {
        $table->id();
        $table->string('application_no')->unique();
        $table->unsignedBigInteger('branch_id');
        $table->unsignedBigInteger('samity_id')->nullable();
        $table->unsignedBigInteger('member_admission_id');
        $table->unsignedBigInteger('loan_product_id');
        $table->unsignedBigInteger('submitted_by')->nullable();
        $table->string('status')->default('pending_disbursement');
        $table->decimal('requested_amount', 15, 2)->default(10000);
        $table->decimal('approved_amount', 15, 2)->default(10000);
        $table->decimal('pending_approved_amount', 15, 2)->nullable();
        $table->decimal('disbursed_amount', 15, 2)->nullable();
        $table->decimal('installment_amount', 15, 2)->nullable();
        $table->integer('number_of_installments')->default(10);
        $table->date('approved_start_date')->nullable();
        $table->date('planned_disbursement_date')->nullable();
        $table->timestamp('disbursed_at')->nullable();
        $table->unsignedBigInteger('disbursed_by')->nullable();
        $table->timestamp('awaiting_takeup_at')->nullable();
        $table->unsignedBigInteger('awaiting_takeup_by')->nullable();
        $table->string('awaiting_note', 500)->nullable();
        $table->string('disbursement_method', 50)->nullable();
        $table->string('disbursement_reference', 100)->nullable();
        $table->unsignedBigInteger('branch_bank_account_id')->nullable();
        $table->date('first_due_date')->nullable();
        $table->decimal('form_fee_amount', 12, 2)->default(0);
        $table->decimal('passbook_fee_amount', 12, 2)->default(0);
        $table->decimal('risk_fund_amount', 12, 2)->default(0);
        $table->decimal('mandatory_savings_amount', 12, 2)->default(0);
        $table->string('disbursement_narration', 500)->nullable();
        $table->json('loan_agreement_data')->nullable();
        $table->json('guarantor_info')->nullable();
        $table->json('nominee_info')->nullable();
        $table->json('asset_info')->nullable();
        $table->json('business_plan')->nullable();
        $table->timestamp('reviewed_at')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('loan_application_approvals', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('loan_application_id');
        $table->string('status')->nullable();
        $table->timestamp('approved_at')->nullable();
        $table->timestamps();
    });
    foreach ([
        'database/migrations/2026_11_25_181000_create_accounting_period_tables.php',
        'database/migrations/2026_11_25_190000_create_accounting_core_tables.php',
        'database/migrations/2026_11_25_210000_create_loan_subledger_tables.php',
        'database/migrations/2026_11_25_220000_create_savings_subledger_tables.php',
        'database/migrations/2026_11_28_110000_create_branch_bank_accounts_and_disbursement_tracking.php',
    ] as $migration) {
        Artisan::call('migrate', ['--path' => $migration]);
    }
});

it('disburses a loan with deductions and posts a balanced multi-line GL journal', function () {
    $role = Role::create(['name' => 'branch_manager', 'display_name' => 'BM']);
    $branch = Branch::create(['name' => 'Dhaka Branch', 'code' => '001', 'accounting_enabled' => true]);
    $user = User::create(['name' => 'BM', 'email' => 'bm@test.local', 'role_id' => $role->id, 'branch_id' => $branch->id]);
    $samity = Samity::create(['branch_id' => $branch->id, 'samity_name' => 'Samity A', 'samity_code' => 'S01']);
    $member = MemberAdmission::create(['application_no' => 'MEM-1', 'branch_id' => $branch->id, 'samity_id' => $samity->id, 'applicant_name_bn' => 'রহিম']);
    $product = LoanProduct::create(['product_name' => 'Jagoron', 'product_code' => '1.1', 'interest_rate' => 20, 'number_of_installments' => 10]);

    app(PostingDefaults::class)->seedStandardChartOfAccounts($user->id);
    $periods = app(AccountingPeriodService::class);
    $fy = $periods->openFinancialYear(2026, $user->id);
    $periods->setBranchDayInitial($fy->id, $branch->id, '2026-11-28', $user->id);
    $periods->startWorkProcess($branch->id, '2026-11-28', $user->id);

    $app = LoanApplication::create([
        'application_no' => 'LN-APP-100',
        'branch_id' => $branch->id,
        'samity_id' => $samity->id,
        'member_admission_id' => $member->id,
        'loan_product_id' => $product->id,
        'status' => LoanApplication::STATUS_PENDING_DISBURSEMENT,
        'requested_amount' => 10000,
        'approved_amount' => 10000,
        'number_of_installments' => 10,
    ]);

    $result = app(LoanDisbursementService::class)->disburseApplication($app, [
        'disbursement_date' => '2026-11-28',
        'disbursed_amount' => 10000,
        'payment_mode' => 'cash',
        'form_fee_amount' => 50,
        'passbook_fee_amount' => 20,
        'risk_fund_amount' => 100,
        'mandatory_savings_amount' => 200,
    ], $user);

    expect($result['application']->status)->toBe(LoanApplication::STATUS_DISBURSED)
        ->and($result['netDisbursedAmount'])->toBe(9630.0)
        ->and($result['loanAccount'])->toBeInstanceOf(LoanAccount::class)
        ->and($result['loanAccount']->installments)->toHaveCount(10);

    $journal = JournalEntry::with('lines')->first();
    expect($journal)->not->toBeNull();
    $totalDebit = $journal->lines->sum('debit_paisa');
    $totalCredit = $journal->lines->sum('credit_paisa');
    expect($totalDebit)->toBe(1000000)
        ->and($totalCredit)->toBe(1000000);
});

it('blocks disbursement when business day is not open and allows deferring to awaiting_takeup', function () {
    $role = Role::create(['name' => 'branch_manager', 'display_name' => 'BM']);
    $branch = Branch::create(['name' => 'Dhaka Branch', 'code' => '001', 'accounting_enabled' => true]);
    $user = User::create(['name' => 'BM', 'email' => 'bm2@test.local', 'role_id' => $role->id, 'branch_id' => $branch->id]);
    $samity = Samity::create(['branch_id' => $branch->id, 'samity_name' => 'Samity A', 'samity_code' => 'S01']);
    $member = MemberAdmission::create(['application_no' => 'MEM-2', 'branch_id' => $branch->id, 'samity_id' => $samity->id, 'applicant_name_bn' => 'করিম']);
    $product = LoanProduct::create(['product_name' => 'Jagoron', 'product_code' => '1.1', 'interest_rate' => 20, 'number_of_installments' => 10]);

    $app = LoanApplication::create([
        'application_no' => 'LN-APP-101',
        'branch_id' => $branch->id,
        'samity_id' => $samity->id,
        'member_admission_id' => $member->id,
        'loan_product_id' => $product->id,
        'status' => LoanApplication::STATUS_PENDING_DISBURSEMENT,
        'requested_amount' => 10000,
        'approved_amount' => 10000,
        'number_of_installments' => 10,
    ]);

    $service = app(LoanDisbursementService::class);

    expect(fn () => $service->disburseApplication($app, [
        'disbursement_date' => '2026-11-28',
        'disbursed_amount' => 10000,
        'payment_mode' => 'cash',
    ], $user))->toThrow(ValidationException::class);

    expect($app->fresh()->status)->toBe(LoanApplication::STATUS_PENDING_DISBURSEMENT);

    $deferred = $service->deferToAwaitingTakeup($app->fresh(), [
        'planned_disbursement_date' => '2026-12-05',
        'awaiting_note' => 'সদস্য আগামী সপ্তাহে নিবেন',
    ], $user);

    expect($deferred->status)->toBe(LoanApplication::STATUS_AWAITING_TAKEUP)
        ->and($deferred->planned_disbursement_date?->format('Y-m-d'))->toBe('2026-12-05')
        ->and($deferred->awaiting_note)->toBe('সদস্য আগামী সপ্তাহে নিবেন');
});
