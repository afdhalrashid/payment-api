<?php

namespace App\Jobs;

use App\Services\RefundService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessRefundJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 120;
    public $backoff = [30, 60, 120];

    public function __construct(
        public int $refundId
    ) {}

    public function handle(RefundService $refundService): void
    {
        $correlationId = uniqid();
        
        Log::info('Processing refund', [
            'correlation_id' => $correlationId,
            'refund_id' => $this->refundId,
            'attempt' => $this->attempts(),
        ]);

        try {
            // Simulate processing with payment gateway
            sleep(1);
            
            $refundService->completeRefund($this->refundId);
            
            Log::info('Refund processed successfully', [
                'correlation_id' => $correlationId,
                'refund_id' => $this->refundId,
            ]);
        } catch (\Exception $e) {
            Log::error('Refund processing failed', [
                'correlation_id' => $correlationId,
                'refund_id' => $this->refundId,
                'error' => $e->getMessage(),
                'attempt' => $this->attempts(),
            ]);
            
            // If last attempt, mark refund as failed
            if ($this->attempts() >= $this->tries) {
                try {
                    $refundService->failRefund($this->refundId, $e->getMessage());
                } catch (\Exception $failException) {
                    Log::critical('Failed to mark refund as failed', [
                        'refund_id' => $this->refundId,
                        'error' => $failException->getMessage(),
                    ]);
                }
            }
            
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::critical('Refund job failed after all retries', [
            'refund_id' => $this->refundId,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);
        
        // DLQ Strategy:
        // 1. This job is moved to failed_jobs table automatically by Laravel
        // 2. Monitor failed_jobs table for alerting
        // 3. Manual intervention required for review
        // 4. Can be retried via: php artisan queue:retry {id}
        // 5. Critical alerts sent via monitoring system
    }
}
