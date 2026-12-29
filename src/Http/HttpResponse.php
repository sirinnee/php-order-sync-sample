<?php

declare(strict_types=1);

namespace App\Http;

final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly ?int $retryAfterSeconds = null,
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /** 429 and 5xx are worth retrying; other 4xx mean the request itself is wrong. */
    public function isRetryable(): bool
    {
        return $this->status === 429 || $this->status >= 500;
    }
}
