<?php

declare(strict_types=1);

namespace App\Queue;

interface JobQueue
{
    /**
     * Adds a job. When $dedupeKey is set and a job with the same key is still waiting,
     * nothing is added and null is returned (a burst of webhooks becomes one job).
     *
     * @param array<string, mixed> $payload
     */
    public function push(
        string $type,
        array $payload,
        string $queue = 'default',
        ?string $dedupeKey = null,
        int $delaySeconds = 0,
        int $maxAttempts = 5,
    ): ?int;

    /** Claims the next available job for this worker, or returns null when the queue is empty. */
    public function reserve(string $queue, string $workerId): ?Job;

    public function complete(Job $job): void;

    /** Puts the job back to be retried after $delaySeconds. */
    public function release(Job $job, int $delaySeconds, string $error): void;

    /** Moves the job to the dead-letter table. */
    public function fail(Job $job, FailureReason $reason, string $error): void;

    /**
     * Records an item that failed before it ever became a job (for example one invalid
     * order inside a valid page), so it can be inspected and replayed like any failed job.
     *
     * @param array<string, mixed> $payload
     */
    public function bury(string $type, array $payload, string $queue, FailureReason $reason, string $error): void;
}
