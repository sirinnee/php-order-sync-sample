<?php

declare(strict_types=1);

namespace App\Webhook;

interface NonceStore
{
    /** Remembers the delivery id. Returns false if it was already seen (a replay). */
    public function rememberOnce(string $deliveryId, \DateTimeImmutable $expiresAt): bool;
}
