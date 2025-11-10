<?php

namespace App\Repositories;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class PaymentRepository
{
    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    public function findById(int $id): ?Payment
    {
        return Payment::with(['order', 'refunds'])
            ->find($id);
    }

    public function findByIdempotencyKey(string $key): ?Payment
    {
        return Payment::where('idempotency_key', $key)->first();
    }

    public function update(Payment $payment, array $data): bool
    {
        return $payment->update($data);
    }

    public function generatePaymentNumber(): string
    {
        return 'PAY-' . strtoupper(uniqid());
    }

    public function getDailySettlement(string $date): array
    {
        $results = Payment::select(
            'status',
            DB::raw('COUNT(*) as count'),
            DB::raw('SUM(amount) as total_amount'),
            'currency'
        )
        ->whereDate('created_at', $date)
        ->groupBy('status', 'currency')
        ->get();

        return [
            'date' => $date,
            'settlements' => $results->map(function ($row) {
                return [
                    'status' => $row->status,
                    'count' => $row->count,
                    'total_amount' => $row->total_amount,
                    'currency' => $row->currency,
                ];
            })->toArray(),
        ];
    }

    public function cleanExpiredIdempotencyKeys(): int
    {
        $expiredTime = now()->subHours(24);
        
        return Payment::where('created_at', '<', $expiredTime)
            ->whereNotNull('idempotency_key')
            ->update(['idempotency_key' => null]);
    }
}
