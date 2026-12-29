<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Exponential backoff with "full jitter": the delay for attempt n is a random value
 * between 0 and min(cap, base * 2^(n-1)). Jitter spreads retries out so that many
 * failing jobs don't hit a recovering API at the same second.
 */
final class BackoffPolicy
{
    /** @var \Closure(int, int): int */
    private readonly \Closure $random;

    /**
     * @param (callable(int, int): int)|null $random returns an int between its two bounds, inclusive
     */
    public function __construct(
        private readonly int $baseSeconds = 10,
        private readonly int $capSeconds = 900,
        ?callable $random = null,
    ) {
        if ($baseSeconds < 1 || $capSeconds < $baseSeconds) {
            throw new \InvalidArgumentException('Backoff needs 1 <= base <= cap.');
        }
        $this->random = $random !== null ? \Closure::fromCallable($random) : random_int(...);
    }

    public function delayForAttempt(int $attempt): int
    {
        $attempt = max(1, $attempt);
        // Cap the exponent first so the multiplication can never overflow.
        $exponent = min($attempt - 1, 30);
        $ceiling = (int) min($this->capSeconds, $this->baseSeconds * (2 ** $exponent));

        return ($this->random)(0, $ceiling);
    }
}
