<?php

declare(strict_types=1);

namespace App\Queue;

use App\Database\Connection;

/**
 * Job queue stored in MariaDB.
 *
 * reserve() uses SELECT ... FOR UPDATE SKIP LOCKED (MariaDB 10.6+), so any number of
 * workers can poll the same queue: each row is locked by one worker and skipped by
 * the others. A job whose worker died is picked up again after the visibility timeout.
 */
final class MysqliJobQueue implements JobQueue
{
    private const MAX_ERROR_LENGTH = 2000;

    public function __construct(
        private readonly Connection $db,
        private readonly int $visibilityTimeoutSeconds = 600,
    ) {
    }

    public function push(
        string $type,
        array $payload,
        string $queue = 'default',
        ?string $dedupeKey = null,
        int $delaySeconds = 0,
        int $maxAttempts = 5,
    ): ?int {
        try {
            $this->db->execute(
                'INSERT INTO jobs (queue, type, payload, dedupe_key, max_attempts, available_at)'
                . ' VALUES (?, ?, ?, ?, ?, NOW(3) + INTERVAL ? SECOND)',
                [$queue, $type, $this->encode($payload), $dedupeKey, max(1, $maxAttempts), max(0, $delaySeconds)],
            );
        } catch (\mysqli_sql_exception $e) {
            if ($dedupeKey !== null && Connection::isDuplicateKey($e)) {
                return null;
            }
            throw $e;
        }

        return $this->db->lastInsertId();
    }

    public function reserve(string $queue, string $workerId): ?Job
    {
        return $this->db->transactional(function (Connection $db) use ($queue, $workerId): ?Job {
            $row = $db->fetchOne(
                'SELECT id, queue, type, payload, attempts, max_attempts FROM jobs'
                . ' WHERE queue = ? AND available_at <= NOW(3)'
                . ' AND (reserved_at IS NULL OR reserved_at < NOW(3) - INTERVAL ? SECOND)'
                . ' ORDER BY available_at, id LIMIT 1'
                . ' FOR UPDATE SKIP LOCKED',
                [$queue, $this->visibilityTimeoutSeconds],
            );
            if ($row === null) {
                return null;
            }

            // Clearing the dedupe key once a job starts means an event that arrives while
            // it runs queues a fresh job, instead of being merged into one already in progress.
            $db->execute(
                'UPDATE jobs SET reserved_by = ?, reserved_at = NOW(3), attempts = attempts + 1, dedupe_key = NULL WHERE id = ?',
                [$workerId, (int) $row['id']],
            );

            return new Job(
                id: (int) $row['id'],
                queue: (string) $row['queue'],
                type: (string) $row['type'],
                payload: $this->decode((string) $row['payload']),
                attempts: (int) $row['attempts'] + 1,
                maxAttempts: (int) $row['max_attempts'],
            );
        });
    }

    public function complete(Job $job): void
    {
        $this->db->execute('DELETE FROM jobs WHERE id = ?', [$job->id]);
    }

    public function release(Job $job, int $delaySeconds, string $error): void
    {
        $this->db->execute(
            'UPDATE jobs SET reserved_by = NULL, reserved_at = NULL, last_error = ?,'
            . ' available_at = NOW(3) + INTERVAL ? SECOND WHERE id = ?',
            [$this->truncate($error), max(0, $delaySeconds), $job->id],
        );
    }

    public function fail(Job $job, FailureReason $reason, string $error): void
    {
        $this->db->transactional(function (Connection $db) use ($job, $reason, $error): void {
            $db->execute(
                'INSERT INTO failed_jobs (job_id, queue, type, payload, attempts, reason, error) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$job->id, $job->queue, $job->type, $this->encode($job->payload), $job->attempts, $reason->value, $this->truncate($error)],
            );
            $db->execute('DELETE FROM jobs WHERE id = ?', [$job->id]);
        });
    }

    public function bury(string $type, array $payload, string $queue, FailureReason $reason, string $error): void
    {
        $this->db->execute(
            'INSERT INTO failed_jobs (job_id, queue, type, payload, attempts, reason, error) VALUES (0, ?, ?, ?, 0, ?, ?)',
            [$queue, $type, $this->encode($payload), $reason->value, $this->truncate($error)],
        );
    }

    /**
     * Puts a dead-lettered job back on its queue with a fresh set of attempts.
     * Returns the new job id, or null if the failed job does not exist or was never a job.
     */
    public function replay(int $failedJobId): ?int
    {
        return $this->db->transactional(function (Connection $db) use ($failedJobId): ?int {
            $row = $db->fetchOne(
                'SELECT queue, type, payload FROM failed_jobs WHERE id = ? AND job_id > 0 FOR UPDATE',
                [$failedJobId],
            );
            if ($row === null) {
                return null;
            }
            $db->execute(
                'INSERT INTO jobs (queue, type, payload, available_at) VALUES (?, ?, ?, NOW(3))',
                [(string) $row['queue'], (string) $row['type'], (string) $row['payload']],
            );
            $jobId = $db->lastInsertId();
            $db->execute('DELETE FROM failed_jobs WHERE id = ?', [$failedJobId]);

            return $jobId;
        });
    }

    /** @param array<string, mixed> $payload */
    private function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            return [];
        }
        /** @var array<string, mixed> $data */
        return $data;
    }

    private function truncate(string $error): string
    {
        return mb_substr($error, 0, self::MAX_ERROR_LENGTH);
    }
}
