<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Domain\Order;

interface OrderRepository
{
    /** Inserts or updates the order and its lines atomically. Calling it twice with the same order is a no-op. */
    public function upsert(Order $order): UpsertOutcome;
}
