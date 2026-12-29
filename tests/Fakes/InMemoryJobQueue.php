<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Queue\FailureReason;
use App\Queue\Job;
use App\Queue\JobQueue;

final class InMemoryJobQueue implements JobQueue
{
    /** @var array<int, array{job: Job, dedupe: ?string, delay: int, reserved: bool}> */
    public array $jobs = [];

    /** @var list<array{type: string, payload: array<string, mixed>, reason: FailureReason, error: string}> */
    public array $failed = [];

    /** @var array<int, int> job id => last release delay */
    public array $releasedWithDelay = [];

    private int $nextId = 1;

    public function push(string $type, array $payload, string $queue = 'default', ?string $dedupeKey = null, int $delaySeconds = 0, int $maxAttempts = 5): ?int
    {
        if ($dedupeKey !== null) {
            foreach ($this->jobs as $entry) {
                if ($entry['dedupe'] === $dedupeKey) {
                    return null;
                }
            }
        }
        $id = $this->nextId++;
        $this->jobs[$id] = ['job' => new Job($id, $queue, $type, $payload, 0, $maxAttempts), 'dedupe' => $dedupeKey, 'delay' => $delaySeconds, 'reserved' => false];

        return $id;
    }

    public function reserve(string $queue, string $workerId): ?Job
    {
        foreach ($this->jobs as $id => $entry) {
            $job = $entry['job'];
            if (!$entry['reserved'] && $job->queue === $queue) {
                $claimed = new Job($job->id, $job->queue, $job->type, $job->payload, $job->attempts + 1, $job->maxAttempts);
                $this->jobs[$id] = ['job' => $claimed, 'dedupe' => null, 'delay' => $entry['delay'], 'reserved' => true];

                return $claimed;
            }
        }

        return null;
    }

    public function complete(Job $job): void
    {
        unset($this->jobs[$job->id]);
    }

    public function release(Job $job, int $delaySeconds, string $error): void
    {
        $this->jobs[$job->id] = ['job' => $job, 'dedupe' => null, 'delay' => $delaySeconds, 'reserved' => false];
        $this->releasedWithDelay[$job->id] = $delaySeconds;
    }

    public function fail(Job $job, FailureReason $reason, string $error): void
    {
        unset($this->jobs[$job->id]);
        $this->failed[] = ['type' => $job->type, 'payload' => $job->payload, 'reason' => $reason, 'error' => $error];
    }

    public function bury(string $type, array $payload, string $queue, FailureReason $reason, string $error): void
    {
        $this->failed[] = ['type' => $type, 'payload' => $payload, 'reason' => $reason, 'error' => $error];
    }

    public function waitingCount(): int
    {
        return count(array_filter($this->jobs, static fn (array $e): bool => !$e['reserved']));
    }
}
