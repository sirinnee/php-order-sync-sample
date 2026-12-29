<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Marketplace\MarketplaceError;
use App\Marketplace\OrderPage;
use App\Pipeline\OrderPayloadValidator;
use App\Pipeline\Pipeline;
use App\Pipeline\Stage\PersistStage;
use App\Pipeline\Stage\TransformStage;
use App\Pipeline\Stage\ValidateStage;
use App\Queue\FailureReason;
use App\Queue\Job;
use App\Queue\PermanentJobFailure;
use App\Sync\SyncOrdersHandler;
use App\Tests\Fakes\FakeMarketplaceClient;
use App\Tests\Fakes\InMemoryCheckpointStore;
use App\Tests\Fakes\InMemoryJobQueue;
use App\Tests\Fakes\InMemoryLogger;
use App\Tests\Fakes\InMemoryOrderRepository;
use App\Tests\Fakes\OrderPayloads;
use PHPUnit\Framework\TestCase;

final class SyncOrdersHandlerTest extends TestCase
{
    private InMemoryOrderRepository $orders;
    private InMemoryCheckpointStore $checkpoints;
    private InMemoryJobQueue $queue;

    protected function setUp(): void
    {
        $this->orders = new InMemoryOrderRepository();
        $this->checkpoints = new InMemoryCheckpointStore();
        $this->queue = new InMemoryJobQueue();
    }

    public function testImportsEveryPageAndSavesTheCursor(): void
    {
        $client = new FakeMarketplaceClient([
            '' => new OrderPage([OrderPayloads::valid('A1'), OrderPayloads::valid('A2')], 'c2'),
            'c2' => new OrderPage([OrderPayloads::valid('A3')], null),
        ]);

        $report = $this->handler($client)->sync('shopify');

        self::assertSame(2, $report->pages);
        self::assertSame(3, $report->inserted);
        self::assertSame('c2', $this->checkpoints->cursorFor('shopify'));
        self::assertSame([null, 'c2'], $client->requestedCursors);
    }

    public function testResumesFromTheSavedCursor(): void
    {
        $this->checkpoints->save('shopify', 'c2');
        $client = new FakeMarketplaceClient(['c2' => new OrderPage([OrderPayloads::valid('A3')], null)]);

        $this->handler($client)->sync('shopify');

        self::assertSame(['c2'], $client->requestedCursors);
    }

    public function testABadOrderIsDeadLetteredAndTheRestStillImport(): void
    {
        $client = new FakeMarketplaceClient([
            '' => new OrderPage([OrderPayloads::valid('GOOD-1'), OrderPayloads::valid("BAD'--"), OrderPayloads::valid('GOOD-2')], null),
        ]);

        $report = $this->handler($client)->sync('shopify');

        self::assertSame(2, $report->inserted);
        self::assertSame(1, $report->rejected);
        self::assertSame('order.import', $this->queue->failed[0]['type']);
        self::assertSame(FailureReason::Permanent, $this->queue->failed[0]['reason']);
    }

    public function testQueuesAContinuationAfterThePageLimit(): void
    {
        $client = new FakeMarketplaceClient([
            '' => new OrderPage([OrderPayloads::valid('A1')], 'c2'),
            'c2' => new OrderPage([OrderPayloads::valid('A2')], 'c3'),
            'c3' => new OrderPage([OrderPayloads::valid('A3')], null),
        ]);

        $report = $this->handler($client, maxPages: 2)->sync('shopify');

        self::assertTrue($report->continued);
        self::assertSame(1, $this->queue->waitingCount());
        self::assertSame('c3', $this->checkpoints->cursorFor('shopify'));
    }

    public function testATemporaryMarketplaceErrorIsRethrownForRetry(): void
    {
        $client = new FakeMarketplaceClient([]);
        $client->nextError = new MarketplaceError('HTTP 503', true);

        $this->expectException(MarketplaceError::class);
        $this->handler($client)->sync('shopify');
    }

    public function testAPermanentMarketplaceErrorIsNotRetried(): void
    {
        $client = new FakeMarketplaceClient([]);
        $client->nextError = new MarketplaceError('HTTP 401', false);

        $this->expectException(PermanentJobFailure::class);
        $this->handler($client)->handle(new Job(1, 'default', SyncOrdersHandler::TYPE, ['channel' => 'shopify'], 1, 5));
    }

    public function testRejectsAJobWithAnInvalidChannel(): void
    {
        $this->expectException(PermanentJobFailure::class);
        $this->handler(new FakeMarketplaceClient([]))
            ->handle(new Job(1, 'default', SyncOrdersHandler::TYPE, ['channel' => '../etc'], 1, 5));
    }

    private function handler(FakeMarketplaceClient $client, int $maxPages = 20): SyncOrdersHandler
    {
        $pipeline = new Pipeline(
            new ValidateStage(new OrderPayloadValidator()),
            new TransformStage(),
            new PersistStage($this->orders),
        );

        return new SyncOrdersHandler($client, $pipeline, $this->checkpoints, $this->queue, new InMemoryLogger(), $maxPages);
    }
}
