<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Logging\JsonLogger;
use App\Tests\Fakes\FrozenClock;
use PHPUnit\Framework\TestCase;

final class JsonLoggerTest extends TestCase
{
    public function testSecretsAreRedactedFromLogs(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $logger = new JsonLogger($stream, FrozenClock::at('2026-12-29 12:00:00'));

        $logger->info('Calling API', ['token' => 'abc123', 'nested' => ['DB_PASSWORD' => 'pw'], 'channel' => 'shopify']);

        rewind($stream);
        $line = (string) stream_get_contents($stream);
        self::assertStringNotContainsString('abc123', $line);
        self::assertStringNotContainsString('"pw"', $line);
        self::assertStringContainsString('"channel":"shopify"', $line);
    }

    public function testLogsListsWithoutFailing(): void
    {
        // Regression: a list in the context (numeric keys) used to make redaction throw.
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $logger = new JsonLogger($stream, FrozenClock::at('2026-12-29 12:00:00'));

        $logger->warning('Order rejected', ['errors' => ['id has an invalid format', 'status is not a known order status']]);

        rewind($stream);
        self::assertStringContainsString('id has an invalid format', (string) stream_get_contents($stream));
    }
}
