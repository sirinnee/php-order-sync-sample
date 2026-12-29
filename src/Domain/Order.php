<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A marketplace order as this system stores it. Money is kept in integer cents:
 * floats are never used for amounts.
 */
final class Order
{
    /** @param non-empty-list<OrderLine> $lines */
    public function __construct(
        public readonly string $channel,
        public readonly string $externalId,
        public readonly OrderStatus $status,
        public readonly string $currency,
        public readonly int $totalCents,
        public readonly ?string $customerEmail,
        public readonly \DateTimeImmutable $placedAt,
        public readonly array $lines,
    ) {
    }

    /**
     * Hash of everything that matters about the order. Re-importing an order whose
     * hash has not changed is a no-op, which makes the import idempotent.
     */
    public function contentHash(): string
    {
        $lines = array_map(
            static fn (OrderLine $line): array => [$line->sku, $line->quantity, $line->unitPriceCents],
            $this->lines,
        );

        return hash('sha256', (string) json_encode([
            $this->channel,
            $this->externalId,
            $this->status->value,
            $this->currency,
            $this->totalCents,
            $this->customerEmail,
            $this->placedAt->format(\DateTimeInterface::ATOM),
            $lines,
        ]));
    }
}
