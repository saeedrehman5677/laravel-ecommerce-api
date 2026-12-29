<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_list_products_with_pagination(): void
    {
        Product::factory()->count(20)->create();

        $this->getJson('/api/products?per_page=5')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 20);
    }

    public function test_products_can_be_searched_and_filtered_by_category(): void
    {
        $electronics = Category::factory()->create(['slug' => 'electronics']);
        Product::factory()->create(['category_id' => $electronics->id, 'name' => 'Wireless Headphones']);
        Product::factory()->create(['name' => 'Cotton T-Shirt']);

        $this->getJson('/api/products?search=headphones')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Wireless Headphones');

        $this->getJson('/api/products?category=electronics')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_inactive_products_are_hidden(): void
    {
        $product = Product::factory()->create(['is_active' => false]);

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/products/{$product->id}")->assertNotFound();
    }

    public function test_admin_can_create_update_and_delete_products(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $category = Category::factory()->create();

        $id = $this->postJson('/api/products', [
            'category_id' => $category->id,
            'name' => 'New Product',
            'price_cents' => 1500,
            'stock' => 10,
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/products/{$id}", ['price_cents' => 2000])
            ->assertOk()->assertJsonPath('data.price_cents', 2000);

        $this->deleteJson("/api/products/{$id}")->assertOk();
        $this->assertDatabaseMissing('products', ['id' => $id]);
    }

    public function test_non_admin_cannot_manage_products_or_categories(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $category = Category::factory()->create();

        $this->postJson('/api/products', [
            'category_id' => $category->id,
            'name' => 'Nope',
            'price_cents' => 100,
        ])->assertForbidden();

        $this->postJson('/api/categories', ['name' => 'Nope'])->assertForbidden();
    }
}
