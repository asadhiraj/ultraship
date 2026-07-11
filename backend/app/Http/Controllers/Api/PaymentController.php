<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use Exception;

class PaymentController extends Controller
{
    protected PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * Refund a successful payment.
     */
    public function refund($paymentId)
    {
        try {
            $this->paymentService->refundPayment($paymentId);

            $payment = Payment::with(['invoice.items', 'invoice.payments'])->findOrFail($paymentId);
            return response()->json([
                'message' => 'Payment refunded successfully',
                'payment' => $payment,
                'invoice' => $payment->invoice,
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }
}
