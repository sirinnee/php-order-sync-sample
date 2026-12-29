<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Queue\FailureReason;
use App\Queue\MysqliJobQueue;

final class MysqliJobQueueTest extends DatabaseTestCase
{
    public function testPushReserveComplete(): void
    {
        $queue = new MysqliJobQueue($this->db);
        $queue->push('test', ['n' => 1]);

        $job = $queue->reserve('default', 'w1');
        self::assertNotNull($job);
        self::assertSame(['n' => 1], $job->payload);
        self::assertSame(1, $job->attempts);

        $queue->complete($job);
        self::assertSame(0, $this->rowCount('jobs'));
    }

    public function testTwoWorkersNeverGetTheSameJob(): void
    {
        $queue = new MysqliJobQueue($this->db);
        $queue->push('test', ['n' => 1]);
        $queue->push('test', ['n' => 2]);

        // A second connection plays a second worker running at the same time.
        $other = new MysqliJobQueue(self::connect());
        $first = $queue->reserve('default', 'w1');
        $second = $other->reserve('default', 'w2');

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNotSame($first->id, $second->id);
        self::assertNull($queue->reserve('default', 'w3'), 'both jobs are taken');
    }

    public function testDedupeKeyKeepsOneWaitingJob(): void
    {
        $queue = new MysqliJobQueue($this->db);

        self::assertNotNull($queue->push('sync', [], dedupeKey: 'sync:shopify'));
        self::assertNull($queue->push('sync', [], dedupeKey: 'sync:shopify'));

        $job = $queue->reserve('default', 'w1');
        self::assertNotNull($job);
        self::assertNotNull($queue->push('sync', [], dedupeKey: 'sync:shopify'), 'a running job no longer blocks a new one');
    }

    public function testReleasedJobWaitsForItsBackoff(): void
    {
        $queue = new MysqliJobQueue($this->db);
        $queue->push('test', []);
        $job = $queue->reserve('default', 'w1');
        self::assertNotNull($job);

        $queue->release($job, 60, 'timeout');

        self::assertNull($queue->reserve('default', 'w1'));
    }

    public function testFailMovesTheJobToTheDeadLetterTableAndReplayBringsItBack(): void
    {
        $queue = new MysqliJobQueue($this->db);
        $queue->push('test', ['n' => 1]);
        $job = $queue->reserve('default', 'w1');
        self::assertNotNull($job);

        $queue->fail($job, FailureReason::Exhausted, 'RuntimeException: still down');
        self::assertSame(0, $this->rowCount('jobs'));
        $failed = $this->db->fetchOne('SELECT id, reason FROM failed_jobs');
        self::assertSame('exhausted', $failed['reason'] ?? null);

        self::assertNotNull($queue->replay((int) ($failed['id'] ?? 0)));
        self::assertSame(1, $this->rowCount('jobs'));
        self::assertSame(0, $this->rowCount('failed_jobs'));
    }
}
