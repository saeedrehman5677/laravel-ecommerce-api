<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    /**
     * Turn the user's cart into an order.
     *
     * Everything runs in one DB transaction: stock is checked and
     * decremented, the order and its items are created with a price
     * snapshot, and the cart is cleared. If any item is out of stock,
     * nothing is written.
     */
    public function checkout(User $user): Order
    {
        return DB::transaction(function () use ($user) {
            $cartItems = $user->cartItems()->with('product')->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            $totalCents = 0;

            // Lock product rows so two checkouts cannot oversell the same stock.
            foreach ($cartItems as $item) {
                $product = Product::whereKey($item->product_id)->lockForUpdate()->first();

                if (! $product->is_active || $product->stock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => "Not enough stock for {$product->name}.",
                    ]);
                }

                $product->decrement('stock', $item->quantity);
                $totalCents += $product->price_cents * $item->quantity;
                $item->setRelation('product', $product);
            }

            $order = $user->orders()->create([
                'status' => OrderStatus::Pending,
                'total_cents' => $totalCents,
            ]);

            foreach ($cartItems as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'unit_price_cents' => $item->product->price_cents,
                    'quantity' => $item->quantity,
                ]);
            }

            $user->cartItems()->delete();

            return $order->load('items');
        });
    }
}
