<?php

declare(strict_types=1);

namespace App\Sync;

use App\Logging\Logger;
use App\Marketplace\MarketplaceClient;
use App\Marketplace\MarketplaceError;
use App\Persistence\CheckpointStore;
use App\Pipeline\OrderImport;
use App\Pipeline\Pipeline;
use App\Pipeline\ValidationFailed;
use App\Queue\FailureReason;
use App\Queue\Job;
use App\Queue\JobHandler;
use App\Queue\JobQueue;
use App\Queue\PermanentJobFailure;

/**
 * Job "orders.sync": fetch -> validate -> transform -> persist, page by page.
 *
 * - The cursor is saved after every page, so a crash or retry resumes where it stopped.
 * - One bad order does not block the others: it goes to failed_jobs and the page continues.
 * - A job handles at most $maxPagesPerJob pages, then queues its own continuation,
 *   which keeps every job short and lets other jobs run in between.
 */
final class SyncOrdersHandler implements JobHandler
{
    public const TYPE = 'orders.sync';
    private const CHANNEL_PATTERN = '/^[a-z0-9_]{1,32}$/';

    public function __construct(
        private readonly MarketplaceClient $marketplace,
        private readonly Pipeline $pipeline,
        private readonly CheckpointStore $checkpoints,
        private readonly JobQueue $queue,
        private readonly Logger $logger,
        private readonly int $maxPagesPerJob = 20,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public static function dedupeKey(string $channel): string
    {
        return self::TYPE . ':' . $channel;
    }

    public function handle(Job $job): void
    {
        $channel = $job->payload['channel'] ?? null;
        if (!is_string($channel) || preg_match(self::CHANNEL_PATTERN, $channel) !== 1) {
            throw new PermanentJobFailure('Job payload has no valid channel.');
        }

        $report = $this->sync($channel);
        $this->logger->info('Order sync finished', ['channel' => $channel] + $report->toArray());
    }

    public function sync(string $channel): SyncReport
    {
        $report = new SyncReport();
        $cursor = $this->checkpoints->cursorFor($channel);

        do {
            try {
                $page = $this->marketplace->fetchOrders($cursor);
            } catch (MarketplaceError $e) {
                if ($e->retryable) {
                    throw $e; // the worker retries the job with backoff
                }
                throw new PermanentJobFailure($e->getMessage(), 0, $e);
            }

            foreach ($page->orders as $payload) {
                try {
                    $result = $this->pipeline->process(OrderImport::fromPayload($channel, $payload));
                    if ($result->outcome !== null) {
                        $report->count($result->outcome);
                    }
                } catch (ValidationFailed $e) {
                    ++$report->rejected;
                    $this->queue->bury('order.import', ['channel' => $channel, 'order' => $payload], 'default', FailureReason::Permanent, $e->getMessage());
                    $this->logger->warning('Order rejected', ['channel' => $channel, 'errors' => $e->errors]);
                }
            }

            ++$report->pages;
            if ($page->nextCursor !== null) {
                $cursor = $page->nextCursor;
                $this->checkpoints->save($channel, $cursor);
            }
        } while ($page->nextCursor !== null && $report->pages < $this->maxPagesPerJob);

        if ($page->nextCursor !== null) {
            $report->continued = true;
            // Keyed on the cursor, so a retried job cannot queue the same continuation twice.
            $this->queue->push(
                self::TYPE,
                ['channel' => $channel],
                dedupeKey: self::dedupeKey($channel) . ':' . substr(hash('sha256', $page->nextCursor), 0, 16),
            );
        }

        return $report;
    }
}
