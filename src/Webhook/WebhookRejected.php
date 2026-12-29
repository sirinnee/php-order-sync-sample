<?php

declare(strict_types=1);

namespace App\Webhook;

final class WebhookRejected extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $httpStatus = 401)
    {
        parent::__construct($reason);
    }
}
