<?php

declare(strict_types=1);

namespace App\Config;

/**
 * All settings come from the environment, never from the repository.
 * Missing required values fail fast at start-up rather than at 3 a.m. in a cron job.
 */
final class Config
{
    public function __construct(
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPassword,
        public readonly string $marketplaceBaseUrl,
        public readonly string $marketplaceToken,
        public readonly string $webhookSecret,
        public readonly int $workerMaxAttempts,
    ) {
    }

    /** @param array<string, string> $env */
    public static function fromEnvironment(array $env): self
    {
        $baseUrl = self::required($env, 'MARKETPLACE_BASE_URL');
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new ConfigException('MARKETPLACE_BASE_URL must be an http(s) URL.');
        }

        $secret = self::required($env, 'WEBHOOK_SECRET');
        if (strlen($secret) < 32) {
            throw new ConfigException('WEBHOOK_SECRET must be at least 32 characters.');
        }

        return new self(
            dbHost: self::required($env, 'DB_HOST'),
            dbPort: self::integer($env, 'DB_PORT', 3306),
            dbName: self::required($env, 'DB_NAME'),
            dbUser: self::required($env, 'DB_USER'),
            dbPassword: $env['DB_PASSWORD'] ?? '',
            marketplaceBaseUrl: rtrim($baseUrl, '/'),
            marketplaceToken: self::required($env, 'MARKETPLACE_TOKEN'),
            webhookSecret: $secret,
            workerMaxAttempts: self::integer($env, 'WORKER_MAX_ATTEMPTS', 5),
        );
    }

    /** @param array<string, string> $env */
    private static function required(array $env, string $key): string
    {
        $value = trim($env[$key] ?? '');
        if ($value === '') {
            throw new ConfigException(sprintf('Missing required environment variable %s.', $key));
        }

        return $value;
    }

    /** @param array<string, string> $env */
    private static function integer(array $env, string $key, int $default): int
    {
        if (!isset($env[$key]) || $env[$key] === '') {
            return $default;
        }
        $value = filter_var($env[$key], FILTER_VALIDATE_INT);
        if ($value === false) {
            throw new ConfigException(sprintf('%s must be an integer.', $key));
        }

        return $value;
    }
}
