<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberPassbook extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_DAMAGED = 'damaged';
    public const STATUS_LOST = 'lost';
    public const STATUS_CLOSED = 'closed';

    public const DEFAULT_FEE_AMOUNT = 10.00;
    public const DEFAULT_FEE_PAISA = 1000;

    protected $fillable = [
        'passbook_lot_id',
        'branch_id',
        'book_number',
        'book_code',
        'member_admission_id',
        'loan_application_id',
        'status',
        'fee_amount',
        'journal_entry_id',
        'issued_at',
        'issued_by',
        'remarks',
    ];

    protected $casts = [
        'book_number' => 'integer',
        'fee_amount' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    public function lot(): BelongsTo
    {
        return $this->belongsTo(PassbookLot::class, 'passbook_lot_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function memberAdmission(): BelongsTo
    {
        return $this->belongsTo(MemberAdmission::class);
    }

    public function loanApplication(): BelongsTo
    {
        return $this->belongsTo(LoanApplication::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
