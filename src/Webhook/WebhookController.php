<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Logging\Logger;
use App\Queue\JobQueue;
use App\Sync\SyncOrdersHandler;

/**
 * POST /webhooks/{channel}: the marketplace says "orders changed".
 *
 * The webhook does no heavy work. It is verified, then it queues one sync job and
 * answers 202 at once. Many webhooks in a row collapse into one queued job
 * thanks to the dedupe key. Error answers are short codes: no stack trace,
 * SQL or internal detail is ever sent back to the caller.
 */
final class WebhookController
{
    private const CHANNEL_PATTERN = '/^[a-z0-9_]{1,32}$/';
    private const EVENTS = ['order.created', 'order.updated', 'order.cancelled'];

    public function __construct(
        private readonly WebhookVerifier $verifier,
        private readonly JobQueue $queue,
        private readonly Logger $logger,
    ) {
    }

    /** @param array<string, string> $headers header names in lower case */
    public function handle(string $method, string $channel, array $headers, string $body): WebhookResponse
    {
        if ($method !== 'POST') {
            return new WebhookResponse(405, ['error' => 'method_not_allowed']);
        }
        if (preg_match(self::CHANNEL_PATTERN, $channel) !== 1) {
            return new WebhookResponse(404, ['error' => 'unknown_channel']);
        }
        if (!str_starts_with(strtolower($headers['content-type'] ?? ''), 'application/json')) {
            return new WebhookResponse(415, ['error' => 'unsupported_media_type']);
        }

        try {
            $this->verifier->verify($headers['x-signature'] ?? null, $headers['x-delivery-id'] ?? null, $body);
        } catch (WebhookRejected $e) {
            $this->logger->warning('Webhook rejected', ['channel' => $channel, 'reason' => $e->reason]);

            return new WebhookResponse($e->httpStatus, ['error' => $e->reason]);
        }

        try {
            $event = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new WebhookResponse(400, ['error' => 'invalid_json']);
        }
        if (!is_array($event) || !in_array($event['event'] ?? null, self::EVENTS, true)) {
            return new WebhookResponse(422, ['error' => 'unsupported_event']);
        }

        $jobId = $this->queue->push(
            SyncOrdersHandler::TYPE,
            ['channel' => $channel],
            dedupeKey: SyncOrdersHandler::dedupeKey($channel),
        );
        $this->logger->info('Webhook accepted', ['channel' => $channel, 'queued' => $jobId !== null]);

        return new WebhookResponse(202, ['status' => 'accepted']);
    }
}
