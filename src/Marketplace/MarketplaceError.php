<?php

declare(strict_types=1);

namespace App\Marketplace;

final class MarketplaceError extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
