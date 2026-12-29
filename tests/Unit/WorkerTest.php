<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Queue\FailureReason;
use App\Queue\Job;
use App\Queue\JobHandler;
use App\Queue\PermanentJobFailure;
use App\Queue\Worker;
use App\Support\BackoffPolicy;
use App\Tests\Fakes\InMemoryJobQueue;
use App\Tests\Fakes\InMemoryLogger;
use PHPUnit\Framework\TestCase;

final class WorkerTest extends TestCase
{
    private InMemoryJobQueue $queue;
    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->queue = new InMemoryJobQueue();
        $this->logger = new InMemoryLogger();
    }

    public function testCompletesASuccessfulJob(): void
    {
        $handler = $this->handler(static function (): void {});
        $this->queue->push('test', ['a' => 1]);

        self::assertTrue($this->worker($handler)->runNext('default', 'w1'));
        self::assertSame([], $this->queue->jobs);
        self::assertSame([], $this->queue->failed);
    }

    public function testRetriesATemporaryFailureWithBackoff(): void
    {
        $handler = $this->handler(static function (): void {
            throw new \RuntimeException('API timeout');
        });
        $id = $this->queue->push('test', []);

        $this->worker($handler)->runNext('default', 'w1');

        self::assertArrayHasKey((int) $id, $this->queue->jobs, 'job is kept for a retry');
        self::assertSame(10, $this->queue->releasedWithDelay[(int) $id]);
        self::assertSame(['Job failed, will retry'], $this->logger->messages('warning'));
    }

    public function testDeadLettersAJobThatRunsOutOfAttempts(): void
    {
        $handler = $this->handler(static function (): void {
            throw new \RuntimeException('still down');
        });
        $this->queue->push('test', [], maxAttempts: 3);
        $worker = $this->worker($handler);

        for ($i = 0; $i < 3; ++$i) {
            $worker->runNext('default', 'w1');
        }

        self::assertSame([], $this->queue->jobs);
        self::assertCount(1, $this->queue->failed);
        self::assertSame(FailureReason::Exhausted, $this->queue->failed[0]['reason']);
    }

    public function testDeadLettersAPermanentFailureAtOnce(): void
    {
        $handler = $this->handler(static function (): void {
            throw new PermanentJobFailure('bad payload');
        });
        $this->queue->push('test', []);

        $this->worker($handler)->runNext('default', 'w1');

        self::assertSame(FailureReason::Permanent, $this->queue->failed[0]['reason']);
    }

    public function testDeadLettersAnUnknownJobType(): void
    {
        $this->queue->push('nobody.handles.this', []);

        $this->worker($this->handler(static function (): void {}))->runNext('default', 'w1');

        self::assertSame(FailureReason::UnknownType, $this->queue->failed[0]['reason']);
    }

    public function testRunStopsWhenTheQueueIsEmpty(): void
    {
        $this->queue->push('test', []);
        $this->queue->push('test', []);

        $done = $this->worker($this->handler(static function (): void {}))->run('default', 'w1', stopWhenEmpty: true);

        self::assertSame(2, $done);
    }

    private function worker(JobHandler $handler): Worker
    {
        $backoff = new BackoffPolicy(10, 600, static fn (int $min, int $max): int => $max);

        return new Worker($this->queue, $backoff, $this->logger, $handler);
    }

    /** @param callable(Job): void $work */
    private function handler(callable $work): JobHandler
    {
        return new class ($work) implements JobHandler {
            /** @var callable(Job): void */
            private $work;

            /** @param callable(Job): void $work */
            public function __construct(callable $work)
            {
                $this->work = $work;
            }

            public function type(): string
            {
                return 'test';
            }

            public function handle(Job $job): void
            {
                ($this->work)($job);
            }
        };
    }
}
