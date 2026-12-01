<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passbook_lots', function (Blueprint $table) {
            $table->id();
            $table->string('lot_no', 64);
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('prefix', 16)->nullable();
            $table->unsignedBigInteger('book_no_from');
            $table->unsignedBigInteger('book_no_to');
            $table->unsignedInteger('total_books');
            $table->date('issued_date');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'lot_no']);
            $table->index(['branch_id', 'issued_date']);
        });

        Schema::create('member_passbooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passbook_lot_id')->constrained('passbook_lots')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedBigInteger('book_number');
            $table->string('book_code', 64)->unique();
            $table->foreignId('member_admission_id')->nullable()->constrained('member_admissions')->nullOnDelete();
            $table->foreignId('loan_application_id')->nullable()->constrained('loan_applications')->nullOnDelete();
            $table->string('status', 24)->default('in_stock');
            $table->decimal('fee_amount', 10, 2)->default(10.00);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'book_number'], 'mp_branch_status_book_idx');
            $table->index(['member_admission_id', 'status'], 'mp_member_status_idx');
        });

        Schema::table('member_admissions', function (Blueprint $table) {
            $table->decimal('admission_fee_amount', 10, 2)->default(10.00)->after('status');
            $table->string('admission_fee_status', 24)->default('pending')->after('admission_fee_amount');
            $table->timestamp('admission_fee_collected_at')->nullable()->after('admission_fee_status');
            $table->foreignId('admission_fee_journal_id')->nullable()->after('admission_fee_collected_at')
                ->constrained('journal_entries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admission_fee_journal_id');
            $table->dropColumn([
                'admission_fee_amount',
                'admission_fee_status',
                'admission_fee_collected_at',
            ]);
        });

        Schema::dropIfExists('member_passbooks');
        Schema::dropIfExists('passbook_lots');
    }
};
