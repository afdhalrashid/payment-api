<?php

namespace App\Repositories;

use App\Models\Refund;

class RefundRepository
{
    public function create(array $data): Refund
    {
        return Refund::create($data);
    }

    public function findById(int $id): ?Refund
    {
        return Refund::with(['payment.order'])
            ->find($id);
    }

    public function update(Refund $refund, array $data): bool
    {
        return $refund->update($data);
    }

    public function generateRefundNumber(): string
    {
        return 'REF-' . strtoupper(uniqid());
    }
}
