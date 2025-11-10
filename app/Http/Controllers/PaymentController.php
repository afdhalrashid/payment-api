<?php

namespace App\Http\Controllers;

use App\DTO\PaymentDTO;
use App\Http\Requests\AuthorizePaymentRequest;
use App\Services\PaymentService;
use App\Jobs\CapturePaymentJob;
use App\Jobs\VoidPaymentJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private PaymentService $paymentService
    ) {}

    public function authorizePayment(AuthorizePaymentRequest $request): JsonResponse
    {
        try {
            $idempotencyKey = $request->header('Idempotency-Key');
            
            if (!$idempotencyKey) {
                return response()->json([
                    'success' => false,
                    'error' => 'Idempotency-Key header is required',
                ], 400);
            }

            $dto = PaymentDTO::fromRequest($request->validated(), $idempotencyKey);
            $payment = $this->paymentService->authorizePayment($dto);

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'status' => $payment->status,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'order' => [
                        'id' => $payment->order->id,
                        'order_number' => $payment->order->order_number,
                        'status' => $payment->order->status,
                    ],
                    'authorized_at' => $payment->authorized_at,
                    'created_at' => $payment->created_at,
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function capture(int $id, Request $request): JsonResponse
    {
        try {
            // Dispatch to background job for async processing
            CapturePaymentJob::dispatch($id);

            return response()->json([
                'success' => true,
                'message' => 'Payment capture initiated',
                'payment_id' => $id,
            ], 202);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function void(int $id, Request $request): JsonResponse
    {
        try {
            // Dispatch to background job for async processing
            VoidPaymentJob::dispatch($id);

            return response()->json([
                'success' => true,
                'message' => 'Payment void initiated',
                'payment_id' => $id,
            ], 202);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
