<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

final class OrderPayloads
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public static function valid(string $id = 'ORD-1001', array $overrides = []): array
    {
        return array_replace([
            'id' => $id,
            'status' => 'paid',
            'currency' => 'USD',
            'total_cents' => 12_500,
            'customer_email' => 'Buyer@Example.com',
            'placed_at' => '2026-12-20T14:30:00+01:00',
            'lines' => [
                ['sku' => 'WS-C2960X-24TS', 'quantity' => 2, 'unit_price_cents' => 5_000],
                ['sku' => 'CAB-ETH-5M', 'quantity' => 1, 'unit_price_cents' => 2_500],
            ],
        ], $overrides);
    }
}
