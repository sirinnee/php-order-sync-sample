<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\OrderStatus;
use App\Persistence\UpsertOutcome;
use App\Pipeline\OrderImport;
use App\Pipeline\OrderPayloadValidator;
use App\Pipeline\Pipeline;
use App\Pipeline\Stage\PersistStage;
use App\Pipeline\Stage\TransformStage;
use App\Pipeline\Stage\ValidateStage;
use App\Pipeline\ValidationFailed;
use App\Tests\Fakes\InMemoryOrderRepository;
use App\Tests\Fakes\OrderPayloads;
use PHPUnit\Framework\TestCase;

final class PipelineTest extends TestCase
{
    private InMemoryOrderRepository $orders;
    private Pipeline $pipeline;

    protected function setUp(): void
    {
        $this->orders = new InMemoryOrderRepository();
        $this->pipeline = new Pipeline(
            new ValidateStage(new OrderPayloadValidator()),
            new TransformStage(),
            new PersistStage($this->orders),
        );
    }

    public function testTransformsAndPersistsAValidOrder(): void
    {
        $result = $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid()));

        self::assertSame(UpsertOutcome::Inserted, $result->outcome);
        $order = $result->requireOrder();
        self::assertSame(OrderStatus::Paid, $order->status);
        self::assertSame('buyer@example.com', $order->customerEmail);
        self::assertSame('2026-12-20 13:30:00', $order->placedAt->format('Y-m-d H:i:s'), 'stored in UTC');
        self::assertCount(2, $order->lines);
    }

    public function testImportingTheSameOrderTwiceChangesNothing(): void
    {
        $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid()));
        $second = $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid()));

        self::assertSame(UpsertOutcome::Unchanged, $second->outcome);
        self::assertCount(1, $this->orders->orders);
    }

    public function testAChangedOrderIsUpdated(): void
    {
        $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid()));
        $result = $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid(overrides: ['status' => 'shipped'])));

        self::assertSame(UpsertOutcome::Updated, $result->outcome);
    }

    public function testAnInvalidOrderStopsBeforeTheDatabase(): void
    {
        try {
            $this->pipeline->process(OrderImport::fromPayload('shopify', OrderPayloads::valid("x' OR 1=1 --")));
            self::fail('Expected ValidationFailed');
        } catch (ValidationFailed $e) {
            self::assertContains('id has an invalid format', $e->errors);
        }
        self::assertSame([], $this->orders->orders);
    }
}
