<?php

declare(strict_types=1);

namespace App\Marketplace;

interface MarketplaceClient
{
    /** Returns the page of orders that comes after $cursor (null = from the start). */
    public function fetchOrders(?string $cursor): OrderPage;
}
