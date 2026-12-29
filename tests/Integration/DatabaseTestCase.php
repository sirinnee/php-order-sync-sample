<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Database\Connection;
use App\Database\Migrator;
use App\Tests\Fakes\InMemoryLogger;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real MariaDB (docker compose up -d, or the CI service).
 * Skipped when DB_HOST is not set, so the unit suite runs anywhere.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $db;

    protected function setUp(): void
    {
        $host = getenv('DB_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('DB_HOST is not set; integration tests need MariaDB.');
        }

        $this->db = self::connect();
        (new Migrator($this->db, dirname(__DIR__, 2) . '/migrations', new InMemoryLogger()))->migrate();
        foreach (['order_lines', 'orders', 'jobs', 'failed_jobs', 'sync_checkpoints', 'webhook_deliveries'] as $table) {
            $this->db->executeTrustedScript('DELETE FROM ' . $table);
        }
    }

    protected static function connect(): Connection
    {
        return Connection::connect(
            (string) getenv('DB_HOST'),
            (int) (getenv('DB_PORT') ?: 3306),
            (string) getenv('DB_NAME'),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD'),
        );
    }

    protected function rowCount(string $table): int
    {
        $row = $this->db->fetchOne('SELECT COUNT(*) AS n FROM ' . $table);

        return (int) ($row['n'] ?? 0);
    }
}
