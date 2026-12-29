<?php

declare(strict_types=1);

namespace App\Webhook;

final class WebhookResponse
{
    /** @param array<string, string> $body */
    public function __construct(
        public readonly int $status,
        public readonly array $body,
    ) {
    }

    public function json(): string
    {
        return json_encode($this->body, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
