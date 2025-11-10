<?php

namespace App\Jobs;

use App\Services\PaymentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CapturePaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 60;
    public $backoff = [10, 30, 60];

    public function __construct(
        public int $paymentId
    ) {}

    public function handle(PaymentService $paymentService): void
    {
        $correlationId = uniqid();
        
        Log::info('Processing payment capture', [
            'correlation_id' => $correlationId,
            'payment_id' => $this->paymentId,
            'attempt' => $this->attempts(),
        ]);

        try {
            $paymentService->capturePayment($this->paymentId);
            
            Log::info('Payment capture completed', [
                'correlation_id' => $correlationId,
                'payment_id' => $this->paymentId,
            ]);
        } catch (\Exception $e) {
            Log::error('Payment capture failed', [
                'correlation_id' => $correlationId,
                'payment_id' => $this->paymentId,
                'error' => $e->getMessage(),
                'attempt' => $this->attempts(),
            ]);
            
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::critical('Payment capture job failed after all retries', [
            'payment_id' => $this->paymentId,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);
        
        // Here you would typically:
        // 1. Send alert to monitoring system
        // 2. Create a ticket for manual review
        // 3. Update payment status to failed
    }
}
