<?php

declare(strict_types=1);

namespace App\Queue;

final class Job
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly int $id,
        public readonly string $queue,
        public readonly string $type,
        public readonly array $payload,
        public readonly int $attempts,
        public readonly int $maxAttempts,
    ) {
    }

    public function hasAttemptsLeft(): bool
    {
        return $this->attempts < $this->maxAttempts;
    }
}
