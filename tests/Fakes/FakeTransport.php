<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Http\HttpTransport;

final class FakeTransport implements HttpTransport
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @param list<HttpResponse|\Throwable> $responses served in order */
    public function __construct(private array $responses)
    {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->responses);
        if ($next === null) {
            throw new \LogicException('No more fake responses.');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
