<?php

declare(strict_types=1);

namespace App\Http;

final class CurlTransport implements HttpTransport
{
    private const MAX_RESPONSE_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly int $connectTimeoutSeconds = 5,
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new NetworkError('Could not initialise curl.');
        }
        $headers = [];
        foreach ($request->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }
        $retryAfter = null;
        $received = 0;

        curl_setopt_array($handle, [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            // TLS checks stay on; redirects are not followed, so a token is never sent to another host.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function (\CurlHandle $ch, int $downloadTotal, int $downloaded) use (&$received): int {
                $received = $downloaded;

                return $downloaded > self::MAX_RESPONSE_BYTES ? 1 : 0; // non-zero aborts the transfer
            },
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $ch, string $line) use (&$retryAfter): int {
                if (preg_match('/^Retry-After:\s*(\d+)\s*$/i', $line, $m) === 1) {
                    $retryAfter = (int) $m[1];
                }

                return strlen($line);
            },
        ]);
        if ($request->body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $request->body);
        }

        $body = curl_exec($handle);
        if (!is_string($body)) {
            $error = $received > self::MAX_RESPONSE_BYTES ? 'response too large' : curl_error($handle);
            curl_close($handle);
            throw new NetworkError('HTTP request failed: ' . $error);
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return new HttpResponse($status, $body, $retryAfter);
    }
}
