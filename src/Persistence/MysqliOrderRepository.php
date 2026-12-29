<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Database\Connection;
use App\Domain\Order;

final class MysqliOrderRepository implements OrderRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function upsert(Order $order): UpsertOutcome
    {
        return $this->db->transactional(function (Connection $db) use ($order): UpsertOutcome {
            // FOR UPDATE locks the row, so two workers importing the same order
            // one after the other cannot both decide to insert it.
            $existing = $db->fetchOne(
                'SELECT id, content_hash FROM orders WHERE channel = ? AND external_id = ? FOR UPDATE',
                [$order->channel, $order->externalId],
            );

            $hash = $order->contentHash();
            $values = [
                $order->status->value,
                $order->currency,
                $order->totalCents,
                $order->customerEmail,
                $order->placedAt->format('Y-m-d H:i:s'),
                $hash,
            ];

            if ($existing === null) {
                $db->execute(
                    'INSERT INTO orders (channel, external_id, status, currency, total_cents, customer_email, placed_at, content_hash)'
                    . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$order->channel, $order->externalId, ...$values],
                );
                $this->insertLines($db, $db->lastInsertId(), $order);

                return UpsertOutcome::Inserted;
            }

            if ($existing['content_hash'] === $hash) {
                return UpsertOutcome::Unchanged;
            }

            $orderId = (int) $existing['id'];
            $db->execute(
                'UPDATE orders SET status = ?, currency = ?, total_cents = ?, customer_email = ?, placed_at = ?, content_hash = ?'
                . ' WHERE id = ?',
                [...$values, $orderId],
            );
            $db->execute('DELETE FROM order_lines WHERE order_id = ?', [$orderId]);
            $this->insertLines($db, $orderId, $order);

            return UpsertOutcome::Updated;
        });
    }

    private function insertLines(Connection $db, int $orderId, Order $order): void
    {
        foreach ($order->lines as $index => $line) {
            $db->execute(
                'INSERT INTO order_lines (order_id, line_no, sku, quantity, unit_price_cents) VALUES (?, ?, ?, ?, ?)',
                [$orderId, $index + 1, $line->sku, $line->quantity, $line->unitPriceCents],
            );
        }
    }
}
