<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Webhook\MysqliNonceStore;

final class MysqliNonceStoreTest extends DatabaseTestCase
{
    public function testADeliveryIdIsAcceptedOnlyOnce(): void
    {
        $store = new MysqliNonceStore($this->db);
        $expires = new \DateTimeImmutable('+10 minutes');

        self::assertTrue($store->rememberOnce('delivery-0001', $expires));
        self::assertFalse($store->rememberOnce('delivery-0001', $expires));
    }
}
