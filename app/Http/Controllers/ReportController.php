<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(
        private PaymentService $paymentService
    ) {}

    public function dailySettlement(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'date' => 'required|date_format:Y-m-d',
            ]);

            $date = $request->input('date');
            $settlement = $this->paymentService->getDailySettlement($date);

            return response()->json([
                'success' => true,
                'data' => $settlement,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
