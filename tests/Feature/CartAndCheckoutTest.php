<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CartAndCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_manage_cart_with_totals(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = Product::factory()->create(['price_cents' => 1000, 'stock' => 10]);

        $itemId = $this->postJson('/api/cart/items', [
            'product_id' => $product->id, 'quantity' => 2,
        ])->assertCreated()->json('data.id');

        // Adding the same product again merges into one line.
        $this->postJson('/api/cart/items', [
            'product_id' => $product->id, 'quantity' => 1,
        ])->assertOk();

        $this->getJson('/api/cart')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('total_cents', 3000);

        $this->patchJson("/api/cart/items/{$itemId}", ['quantity' => 1])->assertOk();
        $this->deleteJson("/api/cart/items/{$itemId}")->assertOk();
        $this->getJson('/api/cart')->assertJsonPath('total_cents', 0);
    }

    public function test_cart_rejects_quantity_above_stock(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = Product::factory()->create(['stock' => 2]);

        $this->postJson('/api/cart/items', [
            'product_id' => $product->id, 'quantity' => 3,
        ])->assertUnprocessable();
    }

    public function test_checkout_creates_order_decrements_stock_and_clears_cart(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $product = Product::factory()->create([
            'name' => 'Headphones', 'price_cents' => 5000, 'stock' => 5,
        ]);

        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2]);

        $this->postJson('/api/orders')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_cents', 10000)
            ->assertJsonPath('data.items.0.product_name', 'Headphones')
            ->assertJsonPath('data.items.0.unit_price_cents', 5000);

        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertDatabaseHas('orders', ['user_id' => $user->id, 'total_cents' => 10000]);
    }

    public function test_checkout_with_empty_cart_fails(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders')->assertUnprocessable();
    }

    public function test_users_only_see_their_own_orders(): void
    {
        $owner = User::factory()->create();
        $order = $owner->orders()->create(['total_cents' => 1000]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/orders/{$order->id}")->assertNotFound();
        $this->getJson('/api/orders')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($owner);
        $this->getJson("/api/orders/{$order->id}")->assertOk();
    }

    public function test_admin_can_update_order_status(): void
    {
        $order = User::factory()->create()->orders()->create(['total_cents' => 1000]);

        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->patchJson("/api/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertOk()->assertJsonPath('data.status', 'shipped');
    }
}
