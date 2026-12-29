<?php

declare(strict_types=1);

namespace App\Marketplace;

final class OrderPage
{
    /** @param list<array<mixed>> $orders raw, unvalidated order payloads */
    public function __construct(
        public readonly array $orders,
        public readonly ?string $nextCursor,
    ) {
    }
}
