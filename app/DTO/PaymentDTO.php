<?php

namespace App\DTO;

class PaymentDTO
{
    public function __construct(
        public int $orderId,
        public int $amount,
        public string $idempotencyKey,
        public string $currency = 'MYR',
        public ?array $metadata = null
    ) {}

    public static function fromRequest(array $data, string $idempotencyKey): self
    {
        return new self(
            orderId: $data['order_id'],
            amount: $data['amount'],
            idempotencyKey: $idempotencyKey,
            currency: $data['currency'] ?? 'MYR',
            metadata: $data['metadata'] ?? null
        );
    }
}
