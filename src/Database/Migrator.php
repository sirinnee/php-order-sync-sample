<?php

declare(strict_types=1);

namespace App\Database;

use App\Logging\Logger;

/**
 * Applies migrations/NNN_name.sql files in order, once each.
 * Applied versions are recorded in schema_migrations so the command is safe to re-run.
 */
final class Migrator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $directory,
        private readonly Logger $logger,
    ) {
    }

    /** @return list<string> the migrations applied in this run */
    public function migrate(): array
    {
        $this->connection->executeTrustedScript(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . ' version VARCHAR(64) NOT NULL PRIMARY KEY,'
            . ' applied_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)'
            . ') ENGINE=InnoDB'
        );

        $applied = array_column($this->connection->fetchAll('SELECT version FROM schema_migrations'), 'version');
        $files = glob(rtrim($this->directory, '/') . '/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_STRING);

        $ran = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (in_array($version, $applied, true)) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new \RuntimeException(sprintf('Cannot read migration %s.', $version));
            }
            // MariaDB commits DDL implicitly, so each file is applied and recorded on its own.
            $this->connection->executeTrustedScript($sql);
            $this->connection->execute('INSERT INTO schema_migrations (version) VALUES (?)', [$version]);
            $this->logger->info('Migration applied', ['version' => $version]);
            $ran[] = $version;
        }

        return $ran;
    }
}
