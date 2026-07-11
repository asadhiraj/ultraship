<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'due_date' => 'date',
        'total_amount_cents' => 'integer',
    ];

    protected $appends = [
        'outstanding_balance_cents',
        'display_status',
    ];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Compute outstanding balance dynamically.
     * outstanding = invoice total - SUM(existing successful payments)
     */
    public function getOutstandingBalanceCentsAttribute(): int
    {
        $successfulPaymentsSum = $this->payments()
            ->where('status', 'success')
            ->sum('amount_cents') ?? 0;

        return max(0, $this->total_amount_cents - $successfulPaymentsSum);
    }

    /**
     * Compute display status dynamically.
     */
    public function getDisplayStatusAttribute(): string
    {
        if ($this->outstanding_balance_cents <= 0) {
            return 'paid';
        }

        if ($this->due_date && now()->startOfDay()->gt($this->due_date->startOfDay())) {
            return 'overdue';
        }

        return $this->status;
    }
}
