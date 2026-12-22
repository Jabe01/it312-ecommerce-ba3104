<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Gateway\GatewayClient;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Pay again" for a pending online payment: opens a fresh checkout on the gateway.
 * The old checkout is abandoned; the new one replaces gateway_reference.
 */
class PaymentRetryController extends Controller
{
    public function __invoke(Request $request, Payment $payment, GatewayClient $gateway)
    {
        // A customer may only retry the payment of their own order.
        abort_unless($payment->order->user_id === $request->user()->id, 403);

        // Only a pending order may be paid again: a cancelled (or already paid) order must not be payable.
        if ($payment->order->status !== Order::PENDING || $payment->method !== 'online' || $payment->status !== Payment::PENDING) {
            return redirect()->route('orders.index')->with('error', 'This order does not need another payment attempt.');
        }

        try {
            $checkout = $gateway->createCheckout($payment);

            $payment->update([
                'gateway_reference' => $checkout['id'],
                'checkout_url' => $checkout['checkout_url'],
            ]);
        } catch (Throwable $e) {
            Log::warning('Could not create a new checkout', ['payment' => $payment->id, 'error' => $e->getMessage()]);

            // Gateway unreachable: fall back to the previous checkout page if there is one.
            if ($payment->checkout_url) {
                return redirect()->away($payment->checkout_url);
            }

            return redirect()->route('orders.index')->with('error', 'The payment gateway is unavailable. Please try again later.');
        }

        return redirect()->away($payment->checkout_url);
    }
}
