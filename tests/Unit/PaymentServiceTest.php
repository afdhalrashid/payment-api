<?php

use App\Services\PaymentService;
use App\DTO\PaymentDTO;
use App\Models\Order;
use App\Repositories\PaymentRepository;
use App\Repositories\OrderRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('payment service handles idempotency correctly', function () {
    $order = Order::factory()->create(['status' => 'PENDING']);
    
    $paymentRepo = app(PaymentRepository::class);
    $orderRepo = app(OrderRepository::class);
    $service = new PaymentService($paymentRepo, $orderRepo);

    $dto = new PaymentDTO(
        orderId: $order->id,
        amount: 10000,
        idempotencyKey: 'test-key-123',
        currency: 'MYR'
    );

    $payment1 = $service->authorizePayment($dto);
    $payment2 = $service->authorizePayment($dto);

    expect($payment1->id)->toBe($payment2->id);
    expect($payment1->idempotency_key)->toBe('test-key-123');
});

test('payment capture updates status correctly', function () {
    $payment = \App\Models\Payment::factory()->create([
        'status' => 'AUTHORIZED',
    ]);

    $service = app(PaymentService::class);
    $captured = $service->capturePayment($payment->id);

    expect($captured->status)->toBe('CAPTURED');
    expect($captured->captured_at)->not->toBeNull();
    expect($captured->order->status)->toBe('FULFILLED');
});

test('payment void updates status correctly', function () {
    $payment = \App\Models\Payment::factory()->create([
        'status' => 'AUTHORIZED',
    ]);

    $service = app(PaymentService::class);
    $voided = $service->voidPayment($payment->id);

    expect($voided->status)->toBe('VOIDED');
    expect($voided->voided_at)->not->toBeNull();
    expect($voided->order->status)->toBe('CANCELLED');
});
