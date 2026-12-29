<?php

declare(strict_types=1);

namespace App\Http;

use App\Support\BackoffPolicy;
use App\Support\Sleeper;

/**
 * Decorator that retries network errors, 429 and 5xx a few times inside one job,
 * honouring Retry-After. If it still fails, the job itself is retried later by the queue.
 */
final class RetryingTransport implements HttpTransport
{
    public function __construct(
        private readonly HttpTransport $inner,
        private readonly BackoffPolicy $backoff,
        private readonly Sleeper $sleeper,
        private readonly int $maxAttempts = 3,
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                $response = $this->inner->send($request);
                if (!$response->isRetryable() || $attempt >= $this->maxAttempts) {
                    return $response;
                }
                $delay = $response->retryAfterSeconds ?? $this->backoff->delayForAttempt($attempt);
            } catch (NetworkError $e) {
                if ($attempt >= $this->maxAttempts) {
                    throw $e;
                }
                $delay = $this->backoff->delayForAttempt($attempt);
            }
            $this->sleeper->sleepMilliseconds(min($delay, 60) * 1000);
        }
    }
}
