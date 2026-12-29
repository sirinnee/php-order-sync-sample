<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Webhook\NonceStore;

final class InMemoryNonceStore implements NonceStore
{
    /** @var array<string, true> */
    private array $seen = [];

    public function rememberOnce(string $deliveryId, \DateTimeImmutable $expiresAt): bool
    {
        if (isset($this->seen[$deliveryId])) {
            return false;
        }
        $this->seen[$deliveryId] = true;

        return true;
    }
}
