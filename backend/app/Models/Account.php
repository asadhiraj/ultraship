<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use HasFactory;

    protected $guarded = ['id'];
    protected $appends = ['balance_cents'];

    public function postings()
    {
        return $this->hasMany(Posting::class);
    }

    /**
     * Compute account balance dynamically from the double-entry postings log.
     * Balance is never stored directly on the accounts table.
     */
    public function getBalanceCentsAttribute(): int
    {
        return (int) $this->postings()->sum('amount_cents');
    }
}
