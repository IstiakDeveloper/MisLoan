<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('loan_applications', 'planned_disbursement_date')) {
                $table->date('planned_disbursement_date')->nullable()->after('awaiting_note');
            }
            if (! Schema::hasColumn('loan_applications', 'branch_bank_account_id')) {
                $table->foreignId('branch_bank_account_id')->nullable()->after('disbursement_reference')
                    ->constrained('branch_bank_accounts')->nullOnDelete();
            }
            if (! Schema::hasColumn('loan_applications', 'first_due_date')) {
                $table->date('first_due_date')->nullable()->after('branch_bank_account_id');
            }
            if (! Schema::hasColumn('loan_applications', 'form_fee_amount')) {
                $table->decimal('form_fee_amount', 12, 2)->default(0)->after('first_due_date');
            }
            if (! Schema::hasColumn('loan_applications', 'passbook_fee_amount')) {
                $table->decimal('passbook_fee_amount', 12, 2)->default(0)->after('form_fee_amount');
            }
            if (! Schema::hasColumn('loan_applications', 'risk_fund_amount')) {
                $table->decimal('risk_fund_amount', 12, 2)->default(0)->after('passbook_fee_amount');
            }
            if (! Schema::hasColumn('loan_applications', 'mandatory_savings_amount')) {
                $table->decimal('mandatory_savings_amount', 12, 2)->default(0)->after('risk_fund_amount');
            }
            if (! Schema::hasColumn('loan_applications', 'disbursement_narration')) {
                $table->string('disbursement_narration', 500)->nullable()->after('mandatory_savings_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('loan_applications', function (Blueprint $table) {
            if (Schema::hasColumn('loan_applications', 'branch_bank_account_id')) {
                $table->dropConstrainedForeignId('branch_bank_account_id');
            }
            $cols = array_filter([
                'planned_disbursement_date',
                'first_due_date',
                'form_fee_amount',
                'passbook_fee_amount',
                'risk_fund_amount',
                'mandatory_savings_amount',
                'disbursement_narration',
            ], fn (string $col) => Schema::hasColumn('loan_applications', $col));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
