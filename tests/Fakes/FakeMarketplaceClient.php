<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Marketplace\MarketplaceClient;
use App\Marketplace\OrderPage;

/** Serves pages keyed by cursor ('' = first page). Throws a queued error on the next call when set. */
final class FakeMarketplaceClient implements MarketplaceClient
{
    /** @var list<?string> */
    public array $requestedCursors = [];

    public ?\Throwable $nextError = null;

    /** @param array<string, OrderPage> $pages */
    public function __construct(private readonly array $pages)
    {
    }

    public function fetchOrders(?string $cursor): OrderPage
    {
        $this->requestedCursors[] = $cursor;
        if ($this->nextError !== null) {
            $error = $this->nextError;
            $this->nextError = null;
            throw $error;
        }

        return $this->pages[$cursor ?? ''] ?? new OrderPage([], null);
    }
}
