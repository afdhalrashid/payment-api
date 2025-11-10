<?php

namespace App\Services;

use App\DTO\PaymentDTO;
use App\Models\Payment;
use App\Models\Order;
use App\Repositories\PaymentRepository;
use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class PaymentService
{
    public function __construct(
        private PaymentRepository $paymentRepository,
        private OrderRepository $orderRepository
    ) {}

    public function authorizePayment(PaymentDTO $dto): Payment
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        // Check idempotency
        $existingPayment = $this->paymentRepository->findByIdempotencyKey($dto->idempotencyKey);
        
        if ($existingPayment) {
            Log::info('Idempotent payment request - returning existing payment', [
                'correlation_id' => $correlationId,
                'idempotency_key' => $dto->idempotencyKey,
                'payment_id' => $existingPayment->id,
            ]);
            
            return $existingPayment;
        }

        // Lock to prevent race conditions on idempotency key
        $lock = Cache::lock('payment:idempotency:' . $dto->idempotencyKey, 10);
        
        try {
            if (!$lock->block(5)) {
                throw new \Exception('Could not acquire lock for payment processing');
            }

            // Double-check after acquiring lock
            $existingPayment = $this->paymentRepository->findByIdempotencyKey($dto->idempotencyKey);
            if ($existingPayment) {
                return $existingPayment;
            }

            return DB::transaction(function () use ($dto, $correlationId) {
                $order = $this->orderRepository->findById($dto->orderId);
                
                if (!$order) {
                    throw new \Exception('Order not found');
                }

                if ($order->status === 'CANCELLED') {
                    throw new \Exception('Cannot authorize payment for cancelled order');
                }

                Log::info('Authorizing payment', [
                    'correlation_id' => $correlationId,
                    'order_id' => $dto->orderId,
                    'amount' => $dto->amount,
                    'idempotency_key' => $dto->idempotencyKey,
                ]);

                $payment = $this->paymentRepository->create([
                    'order_id' => $dto->orderId,
                    'payment_number' => $this->paymentRepository->generatePaymentNumber(),
                    'status' => 'AUTHORIZED',
                    'amount' => $dto->amount,
                    'currency' => $dto->currency,
                    'idempotency_key' => $dto->idempotencyKey,
                    'authorized_at' => now(),
                    'metadata' => $dto->metadata,
                ]);

                // Update order status
                if ($order->status === 'PENDING') {
                    $order->update(['status' => 'CONFIRMED']);
                }

                Log::info('Payment authorized successfully', [
                    'correlation_id' => $correlationId,
                    'payment_id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                ]);

                return $payment->load('order');
            });
        } finally {
            $lock->release();
        }
    }

    public function capturePayment(int $paymentId): Payment
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        return DB::transaction(function () use ($paymentId, $correlationId) {
            $payment = $this->paymentRepository->findById($paymentId);
            
            if (!$payment) {
                throw new \Exception('Payment not found');
            }

            if ($payment->status !== 'AUTHORIZED') {
                throw new \Exception('Payment must be in AUTHORIZED status to capture');
            }

            Log::info('Capturing payment', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'payment_number' => $payment->payment_number,
            ]);

            $this->paymentRepository->update($payment, [
                'status' => 'CAPTURED',
                'captured_at' => now(),
            ]);

            // Update order to fulfilled
            if ($payment->order) {
                $payment->order->update(['status' => 'FULFILLED']);
            }

            Log::info('Payment captured successfully', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
            ]);

            return $payment->fresh();
        });
    }

    public function voidPayment(int $paymentId): Payment
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        return DB::transaction(function () use ($paymentId, $correlationId) {
            $payment = $this->paymentRepository->findById($paymentId);
            
            if (!$payment) {
                throw new \Exception('Payment not found');
            }

            if ($payment->status !== 'AUTHORIZED') {
                throw new \Exception('Payment must be in AUTHORIZED status to void');
            }

            Log::info('Voiding payment', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'payment_number' => $payment->payment_number,
            ]);

            $this->paymentRepository->update($payment, [
                'status' => 'VOIDED',
                'voided_at' => now(),
            ]);

            // Update order to cancelled
            if ($payment->order) {
                $payment->order->update(['status' => 'CANCELLED']);
            }

            Log::info('Payment voided successfully', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
            ]);

            return $payment->fresh();
        });
    }

    public function getDailySettlement(string $date): array
    {
        return $this->paymentRepository->getDailySettlement($date);
    }
}
