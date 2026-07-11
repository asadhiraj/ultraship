<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Transaction extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function postings()
    {
        return $this->hasMany(Posting::class);
    }

    /**
     * Create a transaction and its postings in one database transaction.
     * Reject the write if the postings do not add up to zero.
     */
    public static function createWithPostings(array $transactionData, array $postingsData): self
    {
        // Enforce postings sum to zero (net to zero)
        $sum = array_sum(array_column($postingsData, 'amount_cents'));
        if ($sum !== 0) {
            throw new \Exception("Ledger transaction rejected: Postings do not net to zero. Sum is {$sum} cents.");
        }

        return DB::transaction(function () use ($transactionData, $postingsData) {
            $transaction = self::create($transactionData);

            foreach ($postingsData as $posting) {
                $transaction->postings()->create($posting);
            }

            return $transaction;
        });
    }
}
