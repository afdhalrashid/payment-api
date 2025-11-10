<?php

namespace App\DTO;

class OrderDTO
{
    public function __construct(
        public int $userId,
        public array $items, // Array of OrderItemDTO
        public string $currency = 'MYR'
    ) {}

    public static function fromRequest(array $data): self
    {
        $items = array_map(
            fn($item) => OrderItemDTO::fromArray($item),
            $data['items']
        );

        return new self(
            userId: $data['user_id'],
            items: $items,
            currency: $data['currency'] ?? 'MYR'
        );
    }
}
