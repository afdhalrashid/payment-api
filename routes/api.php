<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReportController;

Route::prefix('v1')->group(function () {
    // Orders (with idempotency)
    Route::post('/orders', [OrderController::class, 'create'])->middleware('idempotency');
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::get('/orders', [OrderController::class, 'index']);
    
    // Payments (rate limited + idempotency)
    Route::middleware(['throttle:payment', 'idempotency'])->group(function () {
        Route::post('/payments', [PaymentController::class, 'authorizePayment']);
        Route::post('/payments/{id}/capture', [PaymentController::class, 'capture']);
        Route::post('/payments/{id}/void', [PaymentController::class, 'void']);
    });
    
    // Refunds (with idempotency)
    Route::post('/refunds', [RefundController::class, 'create'])->middleware(['throttle:payment', 'idempotency']);
    
    // Reports
    Route::get('/reports/daily-settlement', [ReportController::class, 'dailySettlement']);
});
