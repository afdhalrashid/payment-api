<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'payment_number' => 'PAY-' . strtoupper(uniqid()),
            'status' => 'AUTHORIZED',
            'amount' => fake()->numberBetween(1000, 100000),
            'currency' => 'MYR',
            'idempotency_key' => 'key-' . uniqid(),
            'authorized_at' => now(),
        ];
    }
}
