<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.payment.webhook_secret' => $this->secret]);
    }

    private function sendWebhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha256', $body, $this->secret);

        return $this->call('POST', '/api/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_valid_webhook_marks_order_paid(): void
    {
        $order = Order::factory()->create();

        $this->sendWebhook([
            'event' => 'payment.succeeded',
            'order_id' => $order->id,
            'reference' => 'pay_123',
        ])->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('pay_123', $order->payment_reference);
    }

    public function test_duplicate_webhook_is_idempotent(): void
    {
        $order = Order::factory()->create();
        $payload = [
            'event' => 'payment.succeeded',
            'order_id' => $order->id,
            'reference' => 'pay_123',
        ];

        $this->sendWebhook($payload)->assertOk();
        $paidAt = $order->fresh()->paid_at;

        // Provider retries the same event: order must not change again.
        $this->sendWebhook($payload)->assertOk()
            ->assertJsonPath('message', 'Already processed.');

        $this->assertEquals($paidAt, $order->fresh()->paid_at);
    }

    public function test_webhook_with_bad_signature_is_rejected(): void
    {
        $order = Order::factory()->create();

        $this->sendWebhook([
            'event' => 'payment.succeeded',
            'order_id' => $order->id,
        ], signature: 'forged')->assertUnauthorized();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }
}
