<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Contracts\PaymentServiceInterface;
use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateway\GatewayClient;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    /** The gateway posts here. CSRF is disabled for this URI in bootstrap/app.php. */
    public function __invoke(Request $request, PaymentServiceInterface $payments, GatewayClient $gateway)
    {
        $expected = $gateway->expectedSignature($request->getContent());
        $received = (string) $request->header('X-Mock-Signature', '');

        // Without this check, anyone could post a fake webhook and mark an order as paid.
        if (! hash_equals($expected, $received)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payments->handleWebhook($request->json()->all());

        return response()->json(['received' => true]);
    }
}
