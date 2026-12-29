<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderStatus;
use App\Persistence\MysqliOrderRepository;
use App\Persistence\UpsertOutcome;

final class MysqliOrderRepositoryTest extends DatabaseTestCase
{
    public function testInsertThenUnchangedThenUpdated(): void
    {
        $repository = new MysqliOrderRepository($this->db);

        self::assertSame(UpsertOutcome::Inserted, $repository->upsert($this->order('A1', OrderStatus::Paid)));
        self::assertSame(UpsertOutcome::Unchanged, $repository->upsert($this->order('A1', OrderStatus::Paid)));
        self::assertSame(UpsertOutcome::Updated, $repository->upsert($this->order('A1', OrderStatus::Shipped, quantity: 3)));

        self::assertSame(1, $this->rowCount('orders'));
        $line = $this->db->fetchOne('SELECT quantity FROM order_lines');
        self::assertSame(3, (int) ($line['quantity'] ?? 0), 'lines are replaced, not duplicated');
    }

    public function testHostileValuesAreStoredAsPlainText(): void
    {
        // Even if something bypassed validation, bound parameters keep data out of the SQL text.
        $hostile = "x'); DROP TABLE orders; --";
        (new MysqliOrderRepository($this->db))->upsert($this->order($hostile, OrderStatus::Paid));

        $row = $this->db->fetchOne('SELECT external_id FROM orders WHERE external_id = ?', [$hostile]);
        self::assertSame($hostile, $row['external_id'] ?? null);
        self::assertSame(1, $this->rowCount('orders'), 'the orders table is still there');
    }

    private function order(string $id, OrderStatus $status, int $quantity = 2): Order
    {
        return new Order('shopify', $id, $status, 'USD', $quantity * 500, null,
            new \DateTimeImmutable('2026-12-20 13:30:00', new \DateTimeZone('UTC')),
            [new OrderLine('SKU-1', $quantity, 500)]);
    }
}
