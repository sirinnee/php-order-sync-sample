<?php

declare(strict_types=1);

namespace App\Pipeline\Stage;

use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderStatus;
use App\Pipeline\OrderImport;
use App\Pipeline\Stage;

/**
 * Maps a validated marketplace payload to the domain model.
 * Dates are normalised to UTC so every channel stores time the same way.
 */
final class TransformStage implements Stage
{
    public function process(OrderImport $import): OrderImport
    {
        /** @var array{id: string, status: string, currency: string, total_cents: int, customer_email?: string|null, placed_at: string, lines: non-empty-list<array{sku: string, quantity: int, unit_price_cents: int}>} $p */
        $p = $import->payload;

        $placedAt = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $p['placed_at']);
        if ($placedAt === false) {
            throw new \LogicException('placed_at should have been validated.');
        }

        $lines = array_map(
            static fn (array $line): OrderLine => new OrderLine($line['sku'], $line['quantity'], $line['unit_price_cents']),
            $p['lines'],
        );

        $email = $p['customer_email'] ?? null;

        return $import->withOrder(new Order(
            channel: $import->channel,
            externalId: $p['id'],
            status: OrderStatus::from($p['status']),
            currency: $p['currency'],
            totalCents: $p['total_cents'],
            customerEmail: $email !== null ? strtolower($email) : null,
            placedAt: $placedAt->setTimezone(new \DateTimeZone('UTC')),
            lines: $lines,
        ));
    }
}
