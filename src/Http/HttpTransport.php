<?php

declare(strict_types=1);

namespace App\Http;

interface HttpTransport
{
    /** @throws NetworkError when no response was received */
    public function send(HttpRequest $request): HttpResponse;
}
