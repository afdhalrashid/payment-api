<?php

namespace App\Services;

use App\DTO\OrderDTO;
use App\Models\Order;
use App\Models\OrderItem;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private OrderRepository $orderRepository,
        private ProductRepository $productRepository
    ) {}

    public function createOrder(OrderDTO $dto): Order
    {
        return DB::transaction(function () use ($dto) {
            $correlationId = request()->header('X-Request-ID', uniqid());
            
            Log::info('Creating order', [
                'correlation_id' => $correlationId,
                'user_id' => $dto->userId,
                'items_count' => count($dto->items),
            ]);

            // Fetch products and validate
            $productIds = array_map(fn($item) => $item->productId, $dto->items);
            $products = $this->productRepository->findByIds($productIds);
            
            if ($products->count() !== count($productIds)) {
                throw new \Exception('One or more products not found or inactive');
            }

            // Calculate total
            $totalAmount = 0;
            $orderItems = [];

            foreach ($dto->items as $item) {
                $product = $products->firstWhere('id', $item->productId);
                $itemTotal = $product->price * $item->quantity;
                $totalAmount += $itemTotal;

                $orderItems[] = [
                    'product_id' => $product->id,
                    'quantity' => $item->quantity,
                    'unit_price' => $product->price,
                    'total_price' => $itemTotal,
                    'currency' => $dto->currency,
                ];
            }

            // Create order
            $order = $this->orderRepository->create([
                'user_id' => $dto->userId,
                'order_number' => $this->orderRepository->generateOrderNumber(),
                'status' => 'PENDING',
                'total_amount' => $totalAmount,
                'currency' => $dto->currency,
            ]);

            // Create order items
            foreach ($orderItems as $itemData) {
                $order->items()->create($itemData);
            }

            Log::info('Order created successfully', [
                'correlation_id' => $correlationId,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total_amount' => $totalAmount,
            ]);

            return $order->load('items.product');
        });
    }

    public function getOrder(int $id): ?Order
    {
        return $this->orderRepository->findById($id);
    }

    public function getOrdersByUserId(int $userId): array
    {
        return $this->orderRepository->findByUserId($userId)->toArray();
    }

    public function updateOrderStatus(Order $order, string $status): bool
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        Log::info('Updating order status', [
            'correlation_id' => $correlationId,
            'order_id' => $order->id,
            'old_status' => $order->status,
            'new_status' => $status,
        ]);

        return $this->orderRepository->update($order, ['status' => $status]);
    }
}
