<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Exception;

class PaymentService
{
    /**
     * Apply a payment to an invoice.
     * It checks idempotency, guards against overpayment, locks the invoice row, and writes matching ledger entries.
     */
    public function applyPayment(int $invoiceId, int $amountCents, int $customerAccountId, int $companyAccountId, string $idempotencyKey): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $amountCents, $customerAccountId, $companyAccountId, $idempotencyKey) {
            // Lock the invoice row so concurrent payment requests do not interfere with each other
            $invoice = Invoice::where('id', $invoiceId)->lockForUpdate()->firstOrFail();

            // Check for existing payment using the unique idempotency key
            $existingPayment = Payment::where('idempotency_key', $idempotencyKey)->first();
            if ($existingPayment) {
                if ($existingPayment->invoice_id !== $invoiceId) {
                    throw new Exception('Idempotency key already used for a different invoice.');
                }
                return $invoice->refresh();
            }

            // Compute outstanding balance: total_amount_cents - sum of successful payments
            $outstanding = $invoice->outstanding_balance_cents;

            // Reject if payment exceeds outstanding balance (overpayment guard)
            if ($amountCents > $outstanding) {
                throw new Exception("Cannot overpay invoice. Outstanding balance is {$outstanding} cents.");
            }

            if ($invoice->display_status === 'paid') {
                throw new Exception('Invoice is already fully paid.');
            }

            // Create payment record
            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'amount_cents' => $amountCents,
                'idempotency_key' => $idempotencyKey,
                'status' => 'success',
            ]);

            // Create the corresponding debit and credit ledger postings
            $postings = [
                [
                    'account_id' => $companyAccountId,
                    'amount_cents' => $amountCents,
                ],
                [
                    'account_id' => $customerAccountId,
                    'amount_cents' => -$amountCents,
                ],
            ];

            // Record transaction and its postings (net-to-zero validation occurs inside)
            Transaction::createWithPostings([
                'description' => "Payment of " . ($amountCents / 100) . " USD for Invoice #{$invoice->id}",
                'reference_type' => 'payment',
                'reference_id' => $payment->id,
            ], $postings);

            // Update the invoice status if outstanding is fully satisfied
            $newOutstanding = $outstanding - $amountCents;
            if ($newOutstanding <= 0) {
                $invoice->status = 'paid';
            } elseif ($invoice->status === 'draft') {
                $invoice->status = 'sent';
            }

            $invoice->save();

            return $invoice->refresh();
        });
    }

    /**
     * Refund a payment and record the opposite ledger postings.
     */
    public function refundPayment(int $paymentId): Transaction
    {
        return DB::transaction(function () use ($paymentId) {
            $payment = Payment::findOrFail($paymentId);

            if ($payment->status !== 'success') {
                throw new Exception('Cannot refund a payment that is not successful.');
            }

            // Update payment status to refunded.
            // This dynamically updates the invoice's outstanding balance.
            $payment->update(['status' => 'refunded']);

            // Find the original payment transaction
            $originalTx = Transaction::where('reference_type', 'payment')
                ->where('reference_id', $paymentId)
                ->firstOrFail();

            // Reverse the original postings:
            // Debit the customer account, credit the company account
            $postings = $originalTx->postings;
            $companyPosting = $postings->where('amount_cents', '>', 0)->first();
            $customerPosting = $postings->where('amount_cents', '<', 0)->first();

            if (!$companyPosting || !$customerPosting) {
                throw new Exception('Original transaction postings are missing or invalid.');
            }

            $refundPostings = [
                [
                    'account_id' => $customerPosting->account_id,
                    'amount_cents' => abs($customerPosting->amount_cents), // Debit customer
                ],
                [
                    'account_id' => $companyPosting->account_id,
                    'amount_cents' => -$companyPosting->amount_cents, // Credit company
                ],
            ];

            // Re-open the invoice status if it was paid
            $invoice = $payment->invoice;
            if ($invoice->status === 'paid') {
                $invoice->status = 'sent';
                $invoice->save();
            }

            return Transaction::createWithPostings([
                'description' => "Refund of Payment #{$paymentId}",
                'reference_type' => 'refund',
                'reference_id' => $paymentId,
            ], $refundPostings);
        });
    }
}
