<?php

declare(strict_types=1);

namespace App\Domain;

final class OrderLine
{
    public function __construct(
        public readonly string $sku,
        public readonly int $quantity,
        public readonly int $unitPriceCents,
    ) {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Quantity must be at least 1.');
        }
        if ($unitPriceCents < 0) {
            throw new \InvalidArgumentException('Unit price cannot be negative.');
        }
    }

    public function totalCents(): int
    {
        return $this->quantity * $this->unitPriceCents;
    }
}
