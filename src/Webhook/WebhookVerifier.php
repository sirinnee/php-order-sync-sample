<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Support\Clock;

/**
 * Verifies that a webhook really comes from the marketplace and is not a replay.
 *
 * Header:  X-Signature: t=<unix timestamp>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">
 *          X-Delivery-Id: <unique id per delivery>
 *
 * Checks, in this order (cheap checks first, the database last):
 *  1. body size limit
 *  2. header format
 *  3. timestamp within the tolerance window (stops old captured requests)
 *  4. signature, compared in constant time (hash_equals) so timing leaks nothing
 *  5. delivery id never seen before (stops replays inside the window)
 */
final class WebhookVerifier
{
    public const MAX_BODY_BYTES = 256 * 1024;
    private const SIGNATURE_PATTERN = '/^t=(\d{1,12}),v1=([a-f0-9]{64})$/';
    private const DELIVERY_ID_PATTERN = '/^[A-Za-z0-9_-]{8,64}$/';

    public function __construct(
        private readonly string $secret,
        private readonly Clock $clock,
        private readonly NonceStore $nonces,
        private readonly int $toleranceSeconds = 300,
    ) {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('The webhook secret must be at least 32 characters.');
        }
    }

    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . $body, $secret));
    }

    /** @throws WebhookRejected */
    public function verify(?string $signatureHeader, ?string $deliveryId, string $body): void
    {
        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw new WebhookRejected('payload_too_large', 413);
        }
        if ($signatureHeader === null || preg_match(self::SIGNATURE_PATTERN, trim($signatureHeader), $m) !== 1) {
            throw new WebhookRejected('missing_or_malformed_signature');
        }
        if ($deliveryId === null || preg_match(self::DELIVERY_ID_PATTERN, $deliveryId) !== 1) {
            throw new WebhookRejected('missing_or_malformed_delivery_id');
        }

        $timestamp = (int) $m[1];
        $now = $this->clock->now()->getTimestamp();
        if (abs($now - $timestamp) > $this->toleranceSeconds) {
            throw new WebhookRejected('timestamp_outside_tolerance');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $this->secret);
        if (!hash_equals($expected, $m[2])) {
            throw new WebhookRejected('invalid_signature');
        }

        $expiresAt = $this->clock->now()->add(new \DateInterval(sprintf('PT%dS', 2 * $this->toleranceSeconds)));
        if (!$this->nonces->rememberOnce($deliveryId, $expiresAt)) {
            throw new WebhookRejected('replayed_delivery', 409);
        }
    }
}
