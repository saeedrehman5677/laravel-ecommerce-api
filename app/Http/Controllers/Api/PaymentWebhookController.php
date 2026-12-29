<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles payment provider webhooks (Stripe/Tabby/Tamara style).
 *
 * The provider signs the raw request body with HMAC-SHA256 using a shared
 * secret and sends the signature in the X-Payment-Signature header.
 * We verify it with hash_equals() before trusting anything in the payload.
 *
 * Expected payload:
 *   {"event": "payment.succeeded", "order_id": 1, "reference": "pay_123"}
 *
 * The handler is idempotent: providers retry webhooks, so receiving the
 * same event twice must not change the order a second time.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->signatureIsValid($request)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $data = $request->validate([
            'event' => ['required', 'string'],
            'order_id' => ['required', 'integer'],
            'reference' => ['nullable', 'string'],
        ]);

        if ($data['event'] !== 'payment.succeeded') {
            return response()->json(['message' => 'Event ignored.']);
        }

        $order = Order::find($data['order_id']);

        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        // Idempotency: already paid orders are left untouched on retries.
        if ($order->isPaid()) {
            return response()->json(['message' => 'Already processed.']);
        }

        $order->update([
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'payment_reference' => $data['reference'] ?? $order->payment_reference,
        ]);

        return response()->json(['message' => 'Order marked as paid.']);
    }

    private function signatureIsValid(Request $request): bool
    {
        $secret = config('services.payment.webhook_secret');
        $signature = $request->header('X-Payment-Signature');

        if (! $secret || ! $signature) {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }
}
