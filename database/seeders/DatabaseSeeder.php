<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            ['name' => 'Admin', 'password' => 'password', 'is_admin' => true],
        );

        User::updateOrCreate(
            ['email' => 'customer@example.com'],
            ['name' => 'Demo Customer', 'password' => 'password'],
        );

        $catalogue = [
            'Electronics' => [
                ['Wireless Headphones', 12999, 40],
                ['Mechanical Keyboard', 8999, 25],
                ['USB-C Fast Charger', 2499, 120],
            ],
            'Home & Kitchen' => [
                ['Stainless Steel Water Bottle', 1999, 200],
                ['Ceramic Dinner Set', 7499, 15],
            ],
            'Fashion' => [
                ['Classic Cotton T-Shirt', 2999, 80],
                ['Leather Wallet', 4999, 35],
            ],
        ];

        foreach ($catalogue as $categoryName => $products) {
            $category = Category::updateOrCreate(
                ['slug' => Str::slug($categoryName)],
                ['name' => $categoryName],
            );

            foreach ($products as [$name, $priceCents, $stock]) {
                Product::updateOrCreate(
                    ['slug' => Str::slug($name)],
                    [
                        'category_id' => $category->id,
                        'name' => $name,
                        'description' => "Demo product: {$name}.",
                        'price_cents' => $priceCents,
                        'stock' => $stock,
                    ],
                );
            }
        }
    }
}
