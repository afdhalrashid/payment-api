<?php

namespace App\Services;

use App\DTO\RefundDTO;
use App\Models\Refund;
use App\Models\Payment;
use App\Repositories\RefundRepository;
use App\Repositories\PaymentRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RefundService
{
    public function __construct(
        private RefundRepository $refundRepository,
        private PaymentRepository $paymentRepository
    ) {}

    public function createRefund(RefundDTO $dto): Refund
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        return DB::transaction(function () use ($dto, $correlationId) {
            $payment = $this->paymentRepository->findById($dto->paymentId);
            
            if (!$payment) {
                throw new \Exception('Payment not found');
            }

            if (!$payment->canBeRefunded()) {
                throw new \Exception('Payment cannot be refunded');
            }

            $totalRefunded = $payment->totalRefunded();
            $availableAmount = $payment->amount - $totalRefunded;

            if ($dto->amount > $availableAmount) {
                throw new \Exception(
                    "Refund amount exceeds available balance. Available: {$availableAmount}"
                );
            }

            Log::info('Creating refund', [
                'correlation_id' => $correlationId,
                'payment_id' => $dto->paymentId,
                'amount' => $dto->amount,
                'reason' => $dto->reason,
            ]);

            $refund = $this->refundRepository->create([
                'payment_id' => $dto->paymentId,
                'refund_number' => $this->refundRepository->generateRefundNumber(),
                'status' => 'PENDING',
                'amount' => $dto->amount,
                'currency' => $payment->currency,
                'reason' => $dto->reason,
                'metadata' => $dto->metadata,
            ]);

            // Update payment status if fully refunded
            if (($totalRefunded + $dto->amount) >= $payment->amount) {
                $payment->update(['status' => 'REFUNDED']);
            }

            Log::info('Refund created successfully', [
                'correlation_id' => $correlationId,
                'refund_id' => $refund->id,
                'refund_number' => $refund->refund_number,
            ]);

            return $refund->load('payment');
        });
    }

    public function completeRefund(int $refundId): Refund
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        return DB::transaction(function () use ($refundId, $correlationId) {
            $refund = $this->refundRepository->findById($refundId);
            
            if (!$refund) {
                throw new \Exception('Refund not found');
            }

            if ($refund->status !== 'PENDING') {
                throw new \Exception('Refund must be in PENDING status');
            }

            Log::info('Completing refund', [
                'correlation_id' => $correlationId,
                'refund_id' => $refund->id,
            ]);

            $this->refundRepository->update($refund, [
                'status' => 'COMPLETED',
                'completed_at' => now(),
            ]);

            Log::info('Refund completed successfully', [
                'correlation_id' => $correlationId,
                'refund_id' => $refund->id,
            ]);

            return $refund->fresh();
        });
    }

    public function failRefund(int $refundId, string $reason): Refund
    {
        $correlationId = request()->header('X-Request-ID', uniqid());
        
        return DB::transaction(function () use ($refundId, $reason, $correlationId) {
            $refund = $this->refundRepository->findById($refundId);
            
            if (!$refund) {
                throw new \Exception('Refund not found');
            }

            Log::warning('Failing refund', [
                'correlation_id' => $correlationId,
                'refund_id' => $refund->id,
                'reason' => $reason,
            ]);

            $this->refundRepository->update($refund, [
                'status' => 'FAILED',
                'metadata' => array_merge($refund->metadata ?? [], ['failure_reason' => $reason]),
            ]);

            return $refund->fresh();
        });
    }
}
