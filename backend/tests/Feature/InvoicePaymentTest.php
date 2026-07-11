<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\Posting;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Exception;

class InvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected PaymentService $paymentService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService = new PaymentService();
    }

    /**
     * Test: A transaction whose postings don't sum to zero is rejected.
     */
    public function test_non_zero_summing_postings_are_rejected(): void
    {
        $acc1 = Account::create(['name' => 'Account 1', 'type' => 'asset', 'currency' => 'USD']);
        $acc2 = Account::create(['name' => 'Account 2', 'type' => 'revenue', 'currency' => 'USD']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Ledger transaction rejected: Postings do not net to zero');

        Transaction::createWithPostings(
            ['description' => 'Unbalanced Transaction'],
            [
                ['account_id' => $acc1->id, 'amount_cents' => 100],
                ['account_id' => $acc2->id, 'amount_cents' => -50], // Sum is 50, not 0
            ]
        );

        // Verify nothing was saved
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('postings', 0);
    }

    /**
     * Test: Balance derived from a sequence of postings matches the expected value.
     */
    public function test_balance_derived_from_sequence_of_postings(): void
    {
        $acc1 = Account::create(['name' => 'Customer Account', 'type' => 'asset', 'currency' => 'USD']);
        $acc2 = Account::create(['name' => 'Company Account', 'type' => 'revenue', 'currency' => 'USD']);

        // Tx 1: Debit 1000 to acc1, Credit 1000 to acc2
        Transaction::createWithPostings(
            ['description' => 'First Tx'],
            [
                ['account_id' => $acc1->id, 'amount_cents' => 1000],
                ['account_id' => $acc2->id, 'amount_cents' => -1000],
            ]
        );

        // Tx 2: Credit 300 to acc1, Debit 300 to acc2
        Transaction::createWithPostings(
            ['description' => 'Second Tx'],
            [
                ['account_id' => $acc1->id, 'amount_cents' => -300],
                ['account_id' => $acc2->id, 'amount_cents' => 300],
            ]
        );

        // Derivation checks
        $this->assertEquals(700, $acc1->balance_cents);
        $this->assertEquals(-700, $acc2->balance_cents);
    }

    /**
     * Test: A payment exceeding the outstanding balance is rejected.
     */
    public function test_payment_exceeding_outstanding_balance_is_rejected(): void
    {
        $customer = Account::create(['name' => 'Customer', 'type' => 'asset', 'currency' => 'USD']);
        $company = Account::create(['name' => 'UltraShip Corporate', 'type' => 'revenue', 'currency' => 'USD']);

        $invoice = Invoice::create([
            'account_id' => $customer->id,
            'total_amount_cents' => 5000,
            'status' => 'sent',
            'currency' => 'USD',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Cannot overpay invoice');

        $this->paymentService->applyPayment(
            $invoice->id,
            6000, // 6000 > 5000 outstanding
            $customer->id,
            $company->id,
            'idemp-overpay'
        );

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('transactions', 0);
    }

    /**
     * Test: Applying a payment twice with the same idempotency key produces exactly
     * one payment and one set of ledger postings.
     */
    public function test_idempotent_payments_are_not_duplicated(): void
    {
        $customer = Account::create(['name' => 'Customer', 'type' => 'asset', 'currency' => 'USD']);
        $company = Account::create(['name' => 'UltraShip Corporate', 'type' => 'revenue', 'currency' => 'USD']);

        $invoice = Invoice::create([
            'account_id' => $customer->id,
            'total_amount_cents' => 10000,
            'status' => 'sent',
            'currency' => 'USD',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $key = 'idemp-key-123';

        // Apply payment first time
        $invoice1 = $this->paymentService->applyPayment(
            $invoice->id,
            4000,
            $customer->id,
            $company->id,
            $key
        );

        $this->assertEquals(6000, $invoice1->outstanding_balance_cents);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('postings', 2);

        // Apply payment second time with same key
        $invoice2 = $this->paymentService->applyPayment(
            $invoice->id,
            4000,
            $customer->id,
            $company->id,
            $key
        );

        // Verify no new payment or ledger postings were created
        $this->assertEquals(6000, $invoice2->outstanding_balance_cents);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('postings', 2);
    }

    /**
     * Test: Two concurrent payment attempts on the same invoice: only the valid one succeeds.
     * We simulate this by checking that the row lock and validation logic prevent
     * double-application when processed sequentially under transaction state checks.
     */
    public function test_concurrent_payments_prevent_overpayment(): void
    {
        $customer = Account::create(['name' => 'Customer', 'type' => 'asset', 'currency' => 'USD']);
        $company = Account::create(['name' => 'UltraShip Corporate', 'type' => 'revenue', 'currency' => 'USD']);

        // Invoice of 5000 total cents
        $invoice = Invoice::create([
            'account_id' => $customer->id,
            'total_amount_cents' => 5000,
            'status' => 'sent',
            'currency' => 'USD',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        // First payment of 3000 cents
        $this->paymentService->applyPayment(
            $invoice->id,
            3000,
            $customer->id,
            $company->id,
            'concurrent-key-1'
        );

        // Second payment of 3000 cents (exceeds remaining 2000 cents)
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Cannot overpay invoice');

        $this->paymentService->applyPayment(
            $invoice->id,
            3000,
            $customer->id,
            $company->id,
            'concurrent-key-2'
        );
    }

    /**
     * Test: Refund flow keeps the ledger balanced.
     */
    public function test_refund_balances_ledger(): void
    {
        $customer = Account::create(['name' => 'Customer', 'type' => 'asset', 'currency' => 'USD']);
        $company = Account::create(['name' => 'UltraShip Corporate', 'type' => 'revenue', 'currency' => 'USD']);

        $invoice = Invoice::create([
            'account_id' => $customer->id,
            'total_amount_cents' => 10000,
            'status' => 'sent',
            'currency' => 'USD',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        // Apply payment
        $this->paymentService->applyPayment(
            $invoice->id,
            5000,
            $customer->id,
            $company->id,
            'refund-test-key'
        );

        $this->assertEquals(-5000, $customer->balance_cents);
        $this->assertEquals(5000, $company->balance_cents);
        $this->assertEquals(5000, $invoice->fresh()->outstanding_balance_cents);

        // Refund payment
        $payment = Payment::first();
        $this->paymentService->refundPayment($payment->id);

        // Balances should be back to 0
        $this->assertEquals(0, $customer->fresh()->balance_cents);
        $this->assertEquals(0, $company->fresh()->balance_cents);

        // Outstanding balance of invoice should be restored to 10000
        $this->assertEquals(10000, $invoice->fresh()->outstanding_balance_cents);
    }
}
