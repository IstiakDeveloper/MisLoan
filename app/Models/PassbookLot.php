<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PassbookLot extends Model
{
    protected $fillable = [
        'lot_no',
        'branch_id',
        'prefix',
        'book_no_from',
        'book_no_to',
        'total_books',
        'issued_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'book_no_from' => 'integer',
        'book_no_to' => 'integer',
        'total_books' => 'integer',
        'issued_date' => 'date',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function passbooks(): HasMany
    {
        return $this->hasMany(MemberPassbook::class, 'passbook_lot_id');
    }
}
