<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\Fakes\FrozenClock;
use App\Tests\Fakes\InMemoryNonceStore;
use App\Webhook\WebhookRejected;
use App\Webhook\WebhookVerifier;
use PHPUnit\Framework\TestCase;

/**
 * Each test plays one attack and checks that it is turned away for the right reason.
 */
final class WebhookVerifierTest extends TestCase
{
    private const SECRET = 'test-secret-0123456789-abcdefghijklmnop';
    private const BODY = '{"event":"order.created","order_id":"A1"}';

    private FrozenClock $clock;
    private WebhookVerifier $verifier;

    protected function setUp(): void
    {
        $this->clock = FrozenClock::at('2026-12-29 12:00:00');
        $this->verifier = new WebhookVerifier(self::SECRET, $this->clock, new InMemoryNonceStore());
    }

    public function testAcceptsAGenuineDelivery(): void
    {
        $this->verifier->verify($this->signature(), 'delivery-0001', self::BODY);
        $this->addToAssertionCount(1);
    }

    public function testRejectsAForgedSignature(): void
    {
        $forged = WebhookVerifier::sign('an-attacker-guess-0123456789-abcdefgh', $this->now(), self::BODY);
        $this->assertRejected('invalid_signature', $forged, 'delivery-0002', self::BODY);
    }

    public function testRejectsATamperedBody(): void
    {
        $tampered = '{"event":"order.created","order_id":"A1","total":0}';
        $this->assertRejected('invalid_signature', $this->signature(), 'delivery-0003', $tampered);
    }

    public function testRejectsAReplayedDelivery(): void
    {
        $this->verifier->verify($this->signature(), 'delivery-0004', self::BODY);
        $this->assertRejected('replayed_delivery', $this->signature(), 'delivery-0004', self::BODY);
    }

    public function testRejectsAnOldCapturedRequest(): void
    {
        $old = WebhookVerifier::sign(self::SECRET, $this->now() - 3600, self::BODY);
        $this->assertRejected('timestamp_outside_tolerance', $old, 'delivery-0005', self::BODY);
    }

    public function testRejectsAnOversizedPayload(): void
    {
        $huge = str_repeat('a', WebhookVerifier::MAX_BODY_BYTES + 1);
        $this->assertRejected('payload_too_large', WebhookVerifier::sign(self::SECRET, $this->now(), $huge), 'delivery-0006', $huge);
    }

    public function testRejectsAMissingOrMalformedHeader(): void
    {
        $this->assertRejected('missing_or_malformed_signature', null, 'delivery-0007', self::BODY);
        $this->assertRejected('missing_or_malformed_signature', "t=1,v1=zz' OR 1=1", 'delivery-0007', self::BODY);
        $this->assertRejected('missing_or_malformed_delivery_id', $this->signature(), "x'; DROP TABLE webhook_deliveries;--", self::BODY);
    }

    public function testRefusesAWeakSecret(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new WebhookVerifier('short', $this->clock, new InMemoryNonceStore());
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function signature(): string
    {
        return WebhookVerifier::sign(self::SECRET, $this->now(), self::BODY);
    }

    private function assertRejected(string $reason, ?string $signature, string $deliveryId, string $body): void
    {
        try {
            $this->verifier->verify($signature, $deliveryId, $body);
            self::fail("Expected rejection: $reason");
        } catch (WebhookRejected $e) {
            self::assertSame($reason, $e->reason);
        }
    }
}
