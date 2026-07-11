<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Account;
use App\Models\Invoice;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create Customer Account (This will become ID 1)
        $customer = Account::create([
            'name' => 'Customer Account',
            'type' => 'asset',
            'currency' => 'USD',
        ]);

        // 2. Create Company Account (This will become ID 2)
        Account::create([
            'name' => 'UltraShip Corporate',
            'type' => 'revenue',
            'currency' => 'USD',
        ]);

        // 3. Create a Dummy Invoice for the Customer to pay
        $invoice = Invoice::create([
            'account_id' => $customer->id,
            'total_amount_cents' => 50000, // Represents $500.00
            'status' => 'sent',
            'currency' => 'USD',
            'due_date' => '2026-08-01',
        ]);

        $invoice->items()->createMany([
            [
                'description' => 'Freight services',
                'quantity' => 1,
                'unit_price_cents' => 30000,
                'total_amount_cents' => 30000,
            ],
            [
                'description' => 'Handling surcharge',
                'quantity' => 1,
                'unit_price_cents' => 20000,
                'total_amount_cents' => 20000,
            ],
        ]);

        $this->command->info('Ledger seeded: Accounts, invoice, and line items created successfully!');
    }
}