<?php

namespace App\Http\Controllers;

use App\DTO\RefundDTO;
use App\Http\Requests\CreateRefundRequest;
use App\Services\RefundService;
use App\Jobs\ProcessRefundJob;
use Illuminate\Http\JsonResponse;

class RefundController extends Controller
{
    public function __construct(
        private RefundService $refundService
    ) {}

    public function create(CreateRefundRequest $request): JsonResponse
    {
        try {
            $dto = RefundDTO::fromRequest($request->validated());
            $refund = $this->refundService->createRefund($dto);

            // Dispatch to background job for async processing
            ProcessRefundJob::dispatch($refund->id);

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $refund->id,
                    'refund_number' => $refund->refund_number,
                    'status' => $refund->status,
                    'amount' => $refund->amount,
                    'currency' => $refund->currency,
                    'payment' => [
                        'id' => $refund->payment->id,
                        'payment_number' => $refund->payment->payment_number,
                    ],
                    'created_at' => $refund->created_at,
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
