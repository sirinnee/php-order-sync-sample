<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Support\Clock;

final class FrozenClock implements Clock
{
    public function __construct(private \DateTimeImmutable $now)
    {
    }

    public static function at(string $time): self
    {
        return new self(new \DateTimeImmutable($time, new \DateTimeZone('UTC')));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $interval = new \DateInterval(sprintf('PT%dS', abs($seconds)));
        $this->now = $seconds >= 0 ? $this->now->add($interval) : $this->now->sub($interval);
    }
}
