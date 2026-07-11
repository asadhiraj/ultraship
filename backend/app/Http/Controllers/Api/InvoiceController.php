<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Exception;

class InvoiceController extends Controller
{
    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * List all invoices, optionally filtered by X-Account-ID header.
     */
    public function index(Request $request)
    {
        $query = Invoice::with(['items', 'payments'])->orderBy('created_at', 'desc');

        if ($request->header('X-Account-ID')) {
            $query->where('account_id', $request->header('X-Account-ID'));
        }

        return response()->json($query->get());
    }

    /**
     * Show detailed invoice query.
     */
    public function show($id)
    {
        $invoice = Invoice::with(['items', 'payments'])->findOrFail($id);

        return response()->json($invoice);
    }

    /**
     * Process a payment mutation.
     */
    public function pay(Request $request, $id)
    {
        $request->validate([
            'amount_cents' => 'required|integer|min:1',
            'idempotency_key' => 'required|string|max:255',
        ]);

        $invoice = Invoice::findOrFail($id);
        $customerAccountId = $invoice->account_id;

        // Retrieve or create corporate receiving account
        $companyAccount = Account::firstWhere('name', 'UltraShip Corporate')
            ?? Account::create([
                'name' => 'UltraShip Corporate',
                'type' => 'revenue',
                'currency' => $invoice->currency,
            ]);

        if ($companyAccount->id === $customerAccountId) {
            return response()->json(['error' => 'Cannot use invoice account as destination account.'], 400);
        }

        try {
            $updatedInvoice = $this->paymentService->applyPayment(
                $invoice->id,
                $request->amount_cents,
                $customerAccountId,
                $companyAccount->id,
                $request->idempotency_key
            )->load(['items', 'payments']);

            return response()->json([
                'message' => 'Payment applied successfully',
                'invoice' => $updatedInvoice,
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Create a new Invoice.
     * Supports both custom client-defined invoices and dummy mocks.
     */
    public function store(Request $request)
    {
        // Check if this is a custom invoice request
        if ($request->has('items') && $request->has('account_id')) {
            $request->validate([
                'account_id' => 'required|exists:accounts,id',
                'due_date' => 'required|date',
                'currency' => 'nullable|string|size:3',
                'status' => 'nullable|string|in:draft,sent,paid,overdue',
                'items' => 'required|array|min:1',
                'items.*.description' => 'required|string|max:255',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.unit_price_cents' => 'required|integer|min:0',
            ]);

            return DB::transaction(function () use ($request) {
                $totalAmount = array_sum(array_map(function ($item) {
                    return $item['quantity'] * $item['unit_price_cents'];
                }, $request->items));

                $invoice = Invoice::create([
                    'account_id' => $request->account_id,
                    'total_amount_cents' => $totalAmount,
                    'status' => $request->input('status', 'sent'),
                    'currency' => strtoupper($request->input('currency', 'USD')),
                    'due_date' => $request->due_date,
                ]);

                foreach ($request->items as $item) {
                    $invoice->items()->create([
                        'description' => $item['description'],
                        'quantity' => $item['quantity'],
                        'unit_price_cents' => $item['unit_price_cents'],
                        'total_amount_cents' => $item['quantity'] * $item['unit_price_cents'],
                    ]);
                }

                return response()->json($invoice->load(['items', 'payments']), 201);
            });
        }

        // Fallback: Generate mock invoice for testing & quick demo
        $customerAccount = Account::where('name', '!=', 'UltraShip Corporate')
            ->inRandomOrder()
            ->first() ?? Account::create(['name' => 'Customer Account', 'type' => 'asset', 'currency' => 'USD']);

        $lineItems = [
            ['description' => 'Shipping services', 'quantity' => 1, 'unit_price_cents' => 25000],
            ['description' => 'Fuel surcharge', 'quantity' => 2, 'unit_price_cents' => 5000],
        ];

        $totalAmount = array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_price_cents'], $lineItems));

        return DB::transaction(function () use ($customerAccount, $lineItems, $totalAmount) {
            $invoice = Invoice::create([
                'account_id' => $customerAccount->id,
                'total_amount_cents' => $totalAmount,
                'status' => 'sent',
                'currency' => 'USD',
                'due_date' => now()->addDays(30)->toDateString(),
            ]);

            foreach ($lineItems as $item) {
                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price_cents' => $item['unit_price_cents'],
                    'total_amount_cents' => $item['quantity'] * $item['unit_price_cents'],
                ]);
            }

            return response()->json($invoice->load(['items', 'payments']), 201);
        });
    }
}