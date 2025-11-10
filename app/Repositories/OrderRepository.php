<?php

namespace App\Repositories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;

class OrderRepository
{
    public function create(array $data): Order
    {
        return Order::create($data);
    }

    public function findById(int $id): ?Order
    {
        return Order::with(['items.product', 'payments', 'user'])
            ->find($id);
    }

    public function findByOrderNumber(string $orderNumber): ?Order
    {
        return Order::with(['items.product', 'payments'])
            ->where('order_number', $orderNumber)
            ->first();
    }

    public function findByUserId(int $userId): Collection
    {
        return Order::with(['items.product', 'payments'])
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function update(Order $order, array $data): bool
    {
        return $order->update($data);
    }

    public function generateOrderNumber(): string
    {
        return 'ORD-' . strtoupper(uniqid());
    }
}
