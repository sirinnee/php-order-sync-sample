<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Domain\Order;
use App\Persistence\OrderRepository;
use App\Persistence\UpsertOutcome;

final class InMemoryOrderRepository implements OrderRepository
{
    /** @var array<string, Order> */
    public array $orders = [];

    public function upsert(Order $order): UpsertOutcome
    {
        $key = $order->channel . '/' . $order->externalId;
        $existing = $this->orders[$key] ?? null;
        $this->orders[$key] = $order;

        return match (true) {
            $existing === null => UpsertOutcome::Inserted,
            $existing->contentHash() === $order->contentHash() => UpsertOutcome::Unchanged,
            default => UpsertOutcome::Updated,
        };
    }
}
