<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pages the gateway sends the customer back to after paying (or cancelling).
 * The gateway appends ?checkout_id=cs_... to the URL.
 */
class PaymentReturnController extends Controller
{
    public function success(Request $request): View
    {
        return $this->show($request, 'payments::success');
    }

    public function failed(Request $request): View
    {
        return $this->show($request, 'payments::failed');
    }

    private function show(Request $request, string $view): View
    {
        $checkoutId = $request->query('checkout_id');

        abort_unless(is_string($checkoutId) && $checkoutId !== '', 404);

        $payment = Payment::with('order')
            ->where('gateway_reference', $checkoutId)
            ->firstOrFail();

        // A customer may only see the return page of their own order.
        abort_unless($payment->order->user_id === $request->user()->id, 403);

        return view($view, ['payment' => $payment]);
    }
}
