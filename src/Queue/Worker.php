<?php

declare(strict_types=1);

namespace App\Queue;

use App\Logging\Logger;
use App\Support\BackoffPolicy;

/**
 * Pulls jobs from one queue and runs them.
 *
 * - success: the job is deleted
 * - temporary failure: retried later with exponential backoff
 * - permanent failure, unknown type or no attempts left: moved to failed_jobs
 *
 * Error details go to the log and to failed_jobs; nothing leaves the process.
 */
final class Worker
{
    /** @var array<string, JobHandler> */
    private array $handlers = [];

    private bool $stopping = false;

    public function __construct(
        private readonly JobQueue $queue,
        private readonly BackoffPolicy $backoff,
        private readonly Logger $logger,
        JobHandler ...$handlers,
    ) {
        foreach ($handlers as $handler) {
            $this->handlers[$handler->type()] = $handler;
        }
    }

    /** Asks the worker to stop after the current job (used by the SIGTERM handler). */
    public function stop(): void
    {
        $this->stopping = true;
    }

    /**
     * @param int $maxJobs stop after this many jobs (0 = no limit), so cron or a
     *                     supervisor can restart the process and release its memory
     *
     * @return int the number of jobs processed
     */
    public function run(string $queueName, string $workerId, int $maxJobs = 0, bool $stopWhenEmpty = false, int $idleSleepMs = 1000): int
    {
        $processed = 0;
        while (!$this->stopping && ($maxJobs === 0 || $processed < $maxJobs)) {
            if ($this->runNext($queueName, $workerId)) {
                ++$processed;
                continue;
            }
            if ($stopWhenEmpty) {
                break;
            }
            usleep($idleSleepMs * 1000);
        }

        return $processed;
    }

    /** @return bool false when the queue was empty */
    public function runNext(string $queueName, string $workerId): bool
    {
        $job = $this->queue->reserve($queueName, $workerId);
        if ($job === null) {
            return false;
        }

        $context = ['job_id' => $job->id, 'type' => $job->type, 'attempt' => $job->attempts];
        $handler = $this->handlers[$job->type] ?? null;
        if ($handler === null) {
            $this->queue->fail($job, FailureReason::UnknownType, 'No handler registered for ' . $job->type);
            $this->logger->error('Job type has no handler', $context);

            return true;
        }

        $started = microtime(true);
        try {
            $handler->handle($job);
            $this->queue->complete($job);
            $this->logger->info('Job done', $context + ['ms' => (int) round((microtime(true) - $started) * 1000)]);
        } catch (PermanentJobFailure $e) {
            $this->queue->fail($job, FailureReason::Permanent, $this->describe($e));
            $this->logger->error('Job failed permanently', $context + ['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($job->hasAttemptsLeft()) {
                $delay = $this->backoff->delayForAttempt($job->attempts);
                $this->queue->release($job, $delay, $this->describe($e));
                $this->logger->warning('Job failed, will retry', $context + ['retry_in_s' => $delay, 'error' => $e->getMessage()]);
            } else {
                $this->queue->fail($job, FailureReason::Exhausted, $this->describe($e));
                $this->logger->error('Job ran out of attempts', $context + ['error' => $e->getMessage()]);
            }
        }

        return true;
    }

    private function describe(\Throwable $e): string
    {
        return $e::class . ': ' . $e->getMessage();
    }
}
