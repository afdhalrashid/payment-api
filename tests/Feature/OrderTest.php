<?php

use App\Models\User;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('can create an order with valid items', function () {
    $user = User::factory()->create();
    $product1 = Product::factory()->create(['price' => 9900, 'currency' => 'MYR']);
    $product2 = Product::factory()->create(['price' => 19900, 'currency' => 'MYR']);

    $response = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [
            ['product_id' => $product1->id, 'quantity' => 2],
            ['product_id' => $product2->id, 'quantity' => 1],
        ],
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'order_number',
                'status',
                'total_amount',
                'currency',
                'items',
                'created_at',
            ],
        ]);

    expect($response->json('data.status'))->toBe('PENDING');
    expect($response->json('data.total_amount'))->toBe(39700); // (9900*2) + (19900*1)
});

test('cannot create order with invalid product', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [
            ['product_id' => 9999, 'quantity' => 1],
        ],
    ]);

    $response->assertStatus(422);
});

test('can retrieve order by id', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create(['price' => 9900]);
    
    $orderResponse = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ]);

    $orderId = $orderResponse->json('data.id');

    $response = $this->getJson("/api/v1/orders/{$orderId}");

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'order_number',
                'user',
                'items',
                'payments',
            ],
        ]);
});

test('can retrieve orders by user id', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create();

    $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);

    $response = $this->getJson('/api/v1/orders?userId=' . $user->id);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data',
        ]);
});
