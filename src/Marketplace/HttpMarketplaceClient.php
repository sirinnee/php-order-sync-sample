<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Http\HttpRequest;
use App\Http\HttpTransport;

/**
 * REST client for a marketplace "list orders" endpoint with cursor pagination.
 * The response is treated as untrusted input: only its shape is checked here,
 * each order is validated later by the pipeline.
 */
final class HttpMarketplaceClient implements MarketplaceClient
{
    private const CURSOR_PATTERN = '/^[A-Za-z0-9_=-]{1,255}$/';

    public function __construct(
        private readonly HttpTransport $transport,
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly int $pageSize = 100,
    ) {
    }

    public function fetchOrders(?string $cursor): OrderPage
    {
        $query = ['limit' => $this->pageSize];
        if ($cursor !== null) {
            $query['cursor'] = $cursor;
        }
        $response = $this->transport->send(new HttpRequest(
            'GET',
            $this->baseUrl . '/orders?' . http_build_query($query),
            ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->token],
        ));

        if (!$response->isSuccess()) {
            throw new MarketplaceError(sprintf('Marketplace answered HTTP %d', $response->status), $response->isRetryable());
        }

        try {
            $data = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MarketplaceError('Marketplace answered with invalid JSON', true);
        }

        if (!is_array($data) || !isset($data['orders']) || !is_array($data['orders']) || !array_is_list($data['orders'])) {
            throw new MarketplaceError('Marketplace response has no orders list', false);
        }

        $next = $data['next_cursor'] ?? null;
        if ($next !== null && (!is_string($next) || preg_match(self::CURSOR_PATTERN, $next) !== 1)) {
            throw new MarketplaceError('Marketplace returned an invalid cursor', false);
        }

        $orders = [];
        foreach ($data['orders'] as $order) {
            $orders[] = is_array($order) ? $order : ['_invalid' => $order];
        }

        return new OrderPage($orders, $next);
    }
}
