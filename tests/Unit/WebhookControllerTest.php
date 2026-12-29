<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Sync\SyncOrdersHandler;
use App\Tests\Fakes\FrozenClock;
use App\Tests\Fakes\InMemoryJobQueue;
use App\Tests\Fakes\InMemoryLogger;
use App\Tests\Fakes\InMemoryNonceStore;
use App\Webhook\WebhookController;
use App\Webhook\WebhookVerifier;
use PHPUnit\Framework\TestCase;

final class WebhookControllerTest extends TestCase
{
    private const SECRET = 'test-secret-0123456789-abcdefghijklmnop';

    private FrozenClock $clock;
    private InMemoryJobQueue $queue;
    private WebhookController $controller;

    protected function setUp(): void
    {
        $this->clock = FrozenClock::at('2026-12-29 12:00:00');
        $this->queue = new InMemoryJobQueue();
        $this->controller = new WebhookController(
            new WebhookVerifier(self::SECRET, $this->clock, new InMemoryNonceStore()),
            $this->queue,
            new InMemoryLogger(),
        );
    }

    public function testAValidWebhookQueuesOneSyncJob(): void
    {
        $response = $this->send('{"event":"order.created"}', 'delivery-1001');

        self::assertSame(202, $response->status);
        self::assertSame(1, $this->queue->waitingCount());
        $job = array_values($this->queue->jobs)[0]['job'];
        self::assertSame(SyncOrdersHandler::TYPE, $job->type);
        self::assertSame(['channel' => 'shopify'], $job->payload);
    }

    public function testABurstOfWebhooksCollapsesIntoOneJob(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(202, $this->send('{"event":"order.updated"}', 'delivery-200' . $i)->status);
        }

        self::assertSame(1, $this->queue->waitingCount());
    }

    public function testErrorsNeverLeakInternals(): void
    {
        $response = $this->controller->handle('POST', 'shopify', [
            'content-type' => 'application/json',
            'x-signature' => 't=1,v1=' . str_repeat('0', 64),
            'x-delivery-id' => 'delivery-3001',
        ], '{}');

        self::assertSame(401, $response->status);
        self::assertSame('{"error":"timestamp_outside_tolerance"}', $response->json());
        self::assertSame(0, $this->queue->waitingCount());
    }

    public function testRejectsWrongMethodChannelAndContentType(): void
    {
        self::assertSame(405, $this->controller->handle('GET', 'shopify', [], '')->status);
        self::assertSame(404, $this->controller->handle('POST', '../../etc/passwd', [], '')->status);
        self::assertSame(415, $this->controller->handle('POST', 'shopify', ['content-type' => 'text/html'], '')->status);
    }

    public function testRejectsAnUnknownEventEvenWhenSigned(): void
    {
        self::assertSame(422, $this->send('{"event":"account.deleted"}', 'delivery-4001')->status);
        self::assertSame(400, $this->send('{not json', 'delivery-4002')->status);
    }

    public function testJsonOutputIsSafeToEmbedInHtml(): void
    {
        $json = (new \App\Webhook\WebhookResponse(400, ['error' => '<script>alert(1)</script>']))->json();

        self::assertStringNotContainsString('<script>', $json);
    }

    private function send(string $body, string $deliveryId): \App\Webhook\WebhookResponse
    {
        return $this->controller->handle('POST', 'shopify', [
            'content-type' => 'application/json',
            'x-signature' => WebhookVerifier::sign(self::SECRET, $this->clock->now()->getTimestamp(), $body),
            'x-delivery-id' => $deliveryId,
        ], $body);
    }
}
