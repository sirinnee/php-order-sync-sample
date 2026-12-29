<?php

declare(strict_types=1);

namespace App\Logging;

use App\Support\Clock;

/**
 * Writes one JSON object per line (easy to grep, easy to ship to any log tool).
 * Context keys that look like secrets are redacted before anything is written.
 */
final class JsonLogger implements Logger
{
    private const SECRET_KEY_PATTERN = '/(pass(word)?|secret|token|authorization|api[_-]?key|signature)/i';

    /** @param resource $stream */
    public function __construct(
        /** @var resource */
        private $stream,
        private readonly Clock $clock,
    ) {
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /**
     * @param array<mixed> $context
     *
     * @return array<mixed>
     */
    public static function redact(array $context): array
    {
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key) === 1) {
                $context[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $context[$key] = self::redact($value);
            }
        }

        return $context;
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $line = json_encode([
            'ts' => $this->clock->now()->format('Y-m-d\TH:i:s.v\Z'),
            'level' => $level,
            'message' => $message,
            'context' => self::redact($context),
        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        fwrite($this->stream, $line . "\n");
    }
}
