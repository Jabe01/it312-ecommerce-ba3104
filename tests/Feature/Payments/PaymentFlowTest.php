<?php

namespace Tests\Feature\Payments;

use App\Events\PaymentConfirmed;
use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Payments team (Group 7) - Must 4.
 * Online checkout with Http::fake(), webhook signatures, repeated webhooks and the return pages.
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function customer(): User
    {
        return User::where('email', 'customer@shop.test')->firstOrFail();
    }

    /** A pending online payment with its order, without going through the checkout UI. */
    private function makePayment(array $attributes = []): Payment
    {
        $order = Order::create([
            'user_id' => $this->customer()->id,
            'status' => Order::PENDING,
            'subtotal' => 220,
            'discount' => 0,
            'shipping_fee' => 0,
            'total' => 220,
            'payment_method' => 'online',
        ]);

        return Payment::create(array_merge([
            'order_id' => $order->id,
            'method' => 'online',
            'status' => Payment::PENDING,
            'amount' => $order->total,
            'gateway_reference' => 'cs_test_123',
            'checkout_url' => 'http://localhost:9000/pay/cs_test_123',
        ], $attributes));
    }

    private function webhookPayload(Payment $payment, string $type = 'checkout.paid'): array
    {
        return [
            'type' => $type,
            'data' => [
                'id' => $payment->gateway_reference,
                'reference' => 'PAY-'.$payment->id,
                'amount' => (float) $payment->amount,
                'status' => $type === 'checkout.paid' ? 'paid' : 'failed',
            ],
        ];
    }

    /** Posts the exact raw JSON body so the HMAC signature matches what the gateway would sign. */
    private function postWebhook(array $payload, ?string $signature = null)
    {
        $raw = json_encode($payload);
        $signature ??= hash_hmac('sha256', $raw, config('services.payment_gateway.webhook_secret'));

        return $this->call('POST', route('payments.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_MOCK_SIGNATURE' => $signature,
        ], $raw);
    }

    public function test_online_checkout_creates_a_checkout_on_the_gateway(): void
    {
        Http::fake([
            '*/v1/checkouts' => Http::response([
                'id' => 'cs_test_abc123',
                'checkout_url' => 'http://localhost:9000/pay/cs_test_abc123',
                'status' => 'open',
            ], 201),
        ]);

        $customer = $this->customer();
        $product = Product::firstOrFail();

        $this->actingAs($customer)
            ->post(route('cart.add', $product), ['quantity' => 1])
            ->assertRedirect(route('cart.index'));

        $response = $this->actingAs($customer)
            ->post(route('checkout.store'), ['payment_method' => 'online']);

        $order = Order::where('user_id', $customer->id)->firstOrFail();
        $payment = Payment::where('order_id', $order->id)->firstOrFail();

        $response->assertRedirect('http://localhost:9000/pay/cs_test_abc123');
        $this->assertSame(Payment::PENDING, $payment->status);
        $this->assertSame('cs_test_abc123', $payment->gateway_reference);
        $this->assertSame('http://localhost:9000/pay/cs_test_abc123', $payment->checkout_url);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/checkouts')
            && $request['reference'] === 'PAY-'.$payment->id
            && $request->hasHeader('Authorization', 'Bearer sk_test_mock'));
    }

    public function test_success_page_shows_the_order_number_and_status(): void
    {
        $payment = $this->makePayment(['status' => Payment::PAID, 'paid_at' => now()]);

        $this->actingAs($this->customer())
            ->get(route('payments.success', ['checkout_id' => $payment->gateway_reference]))
            ->assertOk()
            ->assertSee($payment->order->number())
            ->assertSee('Payment received')
            ->assertSee('paid');
    }

    public function test_failed_page_shows_the_order_number_and_status(): void
    {
        $payment = $this->makePayment(['status' => Payment::FAILED]);

        $this->actingAs($this->customer())
            ->get(route('payments.failed', ['checkout_id' => $payment->gateway_reference]))
            ->assertOk()
            ->assertSee($payment->order->number())
            ->assertSee('Payment failed')
            ->assertSee('failed');
    }

    public function test_return_page_is_forbidden_for_another_customer(): void
    {
        $payment = $this->makePayment();

        $this->actingAs(User::factory()->create())
            ->get(route('payments.success', ['checkout_id' => $payment->gateway_reference]))
            ->assertForbidden();
    }

    public function test_valid_webhook_signature_marks_the_payment_paid_and_fires_the_event(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $payment = $this->makePayment();

        $this->postWebhook($this->webhookPayload($payment))->assertOk();

        $payment->refresh();
        $this->assertSame(Payment::PAID, $payment->status);
        $this->assertNotNull($payment->paid_at);
        Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $event) => $event->payment->id === $payment->id);
    }

    public function test_invalid_webhook_signature_is_rejected(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $payment = $this->makePayment();

        $this->postWebhook($this->webhookPayload($payment), 'not-the-real-signature')->assertStatus(401);

        $this->assertSame(Payment::PENDING, $payment->fresh()->status);
        Event::assertNotDispatched(PaymentConfirmed::class);
    }

    public function test_repeated_webhook_updates_the_payment_only_once(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $payment = $this->makePayment();
        $payload = $this->webhookPayload($payment);

        $this->postWebhook($payload)->assertOk();
        $paidAt = $payment->fresh()->paid_at->toDateTimeString();

        $this->postWebhook($payload)->assertOk();

        $this->assertSame($paidAt, $payment->fresh()->paid_at->toDateTimeString());
        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);
    }

    public function test_failed_webhook_marks_the_payment_failed_without_firing_the_event(): void
    {
        Event::fake([PaymentConfirmed::class]);

        $payment = $this->makePayment();

        $this->postWebhook($this->webhookPayload($payment, 'checkout.failed'))->assertOk();

        $this->assertSame(Payment::FAILED, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->paid_at);
        Event::assertNotDispatched(PaymentConfirmed::class);
    }
}
