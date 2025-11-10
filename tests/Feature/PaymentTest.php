<?php

use App\Models\User;
use App\Models\Product;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('can authorize payment with idempotency key', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create(['price' => 9900]);
    
    $order = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->json('data');

    $idempotencyKey = 'test-key-' . uniqid();

    $response = $this->postJson('/api/v1/payments', [
        'order_id' => $order['id'],
        'amount' => 9900,
        'currency' => 'MYR',
    ], [
        'Idempotency-Key' => $idempotencyKey,
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'payment_number',
                'status',
                'amount',
                'currency',
                'order',
            ],
        ]);

    expect($response->json('data.status'))->toBe('AUTHORIZED');
});

test('idempotent payment request returns same payment', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create(['price' => 9900]);
    
    $order = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->json('data');

    $idempotencyKey = 'test-key-' . uniqid();

    // First request
    $response1 = $this->postJson('/api/v1/payments', [
        'order_id' => $order['id'],
        'amount' => 9900,
    ], [
        'Idempotency-Key' => $idempotencyKey,
    ]);

    // Second request with same key
    $response2 = $this->postJson('/api/v1/payments', [
        'order_id' => $order['id'],
        'amount' => 9900,
    ], [
        'Idempotency-Key' => $idempotencyKey,
    ]);

    expect($response1->json('data.id'))->toBe($response2->json('data.id'));
    expect($response1->json('data.payment_number'))->toBe($response2->json('data.payment_number'));
});

test('cannot authorize payment without idempotency key', function () {
    $user = User::factory()->create();
    $product = Product::factory()->create(['price' => 9900]);
    
    $order = $this->postJson('/api/v1/orders', [
        'user_id' => $user->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->json('data');

    $response = $this->postJson('/api/v1/payments', [
        'order_id' => $order['id'],
        'amount' => 9900,
    ]);

    $response->assertStatus(400)
        ->assertJson([
            'success' => false,
            'error' => 'Idempotency-Key header is required',
        ]);
});

test('can capture payment via background job', function () {
    Queue::fake();

    $payment = Payment::factory()->create(['status' => 'AUTHORIZED']);

    $response = $this->postJson("/api/v1/payments/{$payment->id}/capture");

    $response->assertStatus(202)
        ->assertJson([
            'success' => true,
            'message' => 'Payment capture initiated',
        ]);

    Queue::assertPushed(\App\Jobs\CapturePaymentJob::class);
});

test('can void payment via background job', function () {
    Queue::fake();

    $payment = Payment::factory()->create(['status' => 'AUTHORIZED']);

    $response = $this->postJson("/api/v1/payments/{$payment->id}/void");

    $response->assertStatus(202)
        ->assertJson([
            'success' => true,
            'message' => 'Payment void initiated',
        ]);

    Queue::assertPushed(\App\Jobs\VoidPaymentJob::class);
});
