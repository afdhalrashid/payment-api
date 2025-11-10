<?php

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('can create refund for captured payment', function () {
    Queue::fake();

    $payment = Payment::factory()->create([
        'status' => 'CAPTURED',
        'amount' => 10000,
    ]);

    $response = $this->postJson('/api/v1/refunds', [
        'payment_id' => $payment->id,
        'amount' => 5000,
        'reason' => 'Customer request',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'refund_number',
                'status',
                'amount',
                'currency',
                'payment',
            ],
        ]);

    expect($response->json('data.status'))->toBe('PENDING');
    expect($response->json('data.amount'))->toBe(5000);

    Queue::assertPushed(\App\Jobs\ProcessRefundJob::class);
});

test('cannot refund more than payment amount', function () {
    $payment = Payment::factory()->create([
        'status' => 'CAPTURED',
        'amount' => 10000,
    ]);

    $response = $this->postJson('/api/v1/refunds', [
        'payment_id' => $payment->id,
        'amount' => 15000,
    ]);

    $response->assertStatus(400);
});

test('can do partial refund', function () {
    Queue::fake();

    $payment = Payment::factory()->create([
        'status' => 'CAPTURED',
        'amount' => 10000,
    ]);

    // First refund
    $this->postJson('/api/v1/refunds', [
        'payment_id' => $payment->id,
        'amount' => 3000,
    ])->assertStatus(201);

    // Second refund
    $response = $this->postJson('/api/v1/refunds', [
        'payment_id' => $payment->id,
        'amount' => 2000,
    ]);

    $response->assertStatus(201);

    expect($payment->fresh()->totalRefunded())->toBe(5000);
});
