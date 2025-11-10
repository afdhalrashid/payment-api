<?php

namespace App\DTO;

class RefundDTO
{
    public function __construct(
        public int $paymentId,
        public int $amount,
        public ?string $reason = null,
        public ?array $metadata = null
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            paymentId: $data['payment_id'],
            amount: $data['amount'],
            reason: $data['reason'] ?? null,
            metadata: $data['metadata'] ?? null
        );
    }
}
