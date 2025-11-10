<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::create([
            'name' => 'Starter Plan',
            'description' => 'Perfect for individuals and small projects',
            'price' => 9900, // RM 99.00
            'currency' => 'MYR',
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Pro Plan',
            'description' => 'For growing businesses and teams',
            'price' => 19900, // RM 199.00
            'currency' => 'MYR',
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Enterprise Plan',
            'description' => 'For large organizations',
            'price' => 49900, // RM 499.00
            'currency' => 'MYR',
            'is_active' => true,
        ]);
    }
}
