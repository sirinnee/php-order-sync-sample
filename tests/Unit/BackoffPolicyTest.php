<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\BackoffPolicy;
use PHPUnit\Framework\TestCase;

final class BackoffPolicyTest extends TestCase
{
    public function testCeilingDoublesEachAttemptUpToTheCap(): void
    {
        // A "random" function that always picks the maximum shows the ceiling.
        $policy = new BackoffPolicy(10, 60, static fn (int $min, int $max): int => $max);

        self::assertSame(10, $policy->delayForAttempt(1));
        self::assertSame(20, $policy->delayForAttempt(2));
        self::assertSame(40, $policy->delayForAttempt(3));
        self::assertSame(60, $policy->delayForAttempt(4));
        self::assertSame(60, $policy->delayForAttempt(500), 'no overflow on huge attempt numbers');
    }

    public function testDelayIsJitteredBetweenZeroAndTheCeiling(): void
    {
        $policy = new BackoffPolicy(10, 900);
        for ($i = 0; $i < 50; ++$i) {
            $delay = $policy->delayForAttempt(3);
            self::assertGreaterThanOrEqual(0, $delay);
            self::assertLessThanOrEqual(40, $delay);
        }
    }

    public function testRejectsAnInvalidConfiguration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BackoffPolicy(100, 10);
    }
}
