<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Http\HttpResponse;
use App\Http\NetworkError;
use App\Http\RetryingTransport;
use App\Marketplace\HttpMarketplaceClient;
use App\Marketplace\MarketplaceError;
use App\Support\BackoffPolicy;
use App\Tests\Fakes\FakeTransport;
use App\Tests\Fakes\RecordingSleeper;
use PHPUnit\Framework\TestCase;

final class HttpMarketplaceClientTest extends TestCase
{
    public function testReadsAPageAndSendsTheTokenAsAHeader(): void
    {
        $transport = new FakeTransport([new HttpResponse(200, '{"orders":[{"id":"A1"}],"next_cursor":"abc"}')]);
        $client = new HttpMarketplaceClient($transport, 'https://api.example.test', 'secret-token');

        $page = $client->fetchOrders('c1');

        self::assertSame('abc', $page->nextCursor);
        self::assertSame([['id' => 'A1']], $page->orders);
        self::assertSame('Bearer secret-token', $transport->requests[0]->headers['Authorization']);
        self::assertStringNotContainsString('secret-token', $transport->requests[0]->url, 'token never goes in the URL');
        self::assertStringContainsString('cursor=c1', $transport->requests[0]->url);
    }

    public function testRejectsAnInjectedCursor(): void
    {
        $transport = new FakeTransport([new HttpResponse(200, '{"orders":[],"next_cursor":"x&admin=1"}')]);

        $this->expectException(MarketplaceError::class);
        (new HttpMarketplaceClient($transport, 'https://api.example.test', 't'))->fetchOrders(null);
    }

    public function testMarksServerErrorsAsRetryableAndAuthErrorsAsNot(): void
    {
        foreach ([503 => true, 401 => false] as $status => $retryable) {
            $client = new HttpMarketplaceClient(new FakeTransport([new HttpResponse($status, '')]), 'https://api.example.test', 't');
            try {
                $client->fetchOrders(null);
                self::fail('Expected MarketplaceError');
            } catch (MarketplaceError $e) {
                self::assertSame($retryable, $e->retryable);
            }
        }
    }

    public function testRetryingTransportRetriesThenSucceeds(): void
    {
        $inner = new FakeTransport([
            new NetworkError('connection reset'),
            new HttpResponse(429, '', retryAfterSeconds: 2),
            new HttpResponse(200, '{"orders":[]}'),
        ]);
        $sleeper = new RecordingSleeper();
        $transport = new RetryingTransport($inner, new BackoffPolicy(1, 30, static fn (int $min, int $max): int => $max), $sleeper);

        $page = (new HttpMarketplaceClient($transport, 'https://api.example.test', 't'))->fetchOrders(null);

        self::assertSame([], $page->orders);
        self::assertSame([1000, 2000], $sleeper->sleeps, 'backoff, then the Retry-After header');
    }
}
