<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * The payload can never succeed, so retrying is pointless: it goes to the dead-letter table.
 */
final class ValidationFailed extends \RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid order payload: ' . implode('; ', $errors));
    }
}
