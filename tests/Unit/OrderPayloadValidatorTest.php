<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Pipeline\OrderPayloadValidator;
use App\Tests\Fakes\OrderPayloads;
use PHPUnit\Framework\TestCase;

final class OrderPayloadValidatorTest extends TestCase
{
    private OrderPayloadValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new OrderPayloadValidator();
    }

    public function testAcceptsAValidOrder(): void
    {
        self::assertSame([], $this->validator->validate(OrderPayloads::valid()));
    }

    public function testRejectsSqlInjectionInTheOrderId(): void
    {
        $errors = $this->validator->validate(OrderPayloads::valid("1'; DROP TABLE orders; --"));

        self::assertContains('id has an invalid format', $errors);
    }

    public function testRejectsSqlInjectionInASku(): void
    {
        $payload = OrderPayloads::valid(overrides: ['lines' => [
            ['sku' => "X' OR '1'='1", 'quantity' => 1, 'unit_price_cents' => 12_500],
        ]]);

        self::assertContains('lines[0].sku has an invalid format', $this->validator->validate($payload));
    }

    public function testRejectsMarkupAndControlCharactersInIdentifiers(): void
    {
        self::assertNotSame([], $this->validator->validate(OrderPayloads::valid('<script>alert(1)</script>')));
        self::assertNotSame([], $this->validator->validate(OrderPayloads::valid("ORD\0-1")));
    }

    public function testRejectsAmountsSentAsStringsOrFloats(): void
    {
        self::assertNotSame([], $this->validator->validate(OrderPayloads::valid(overrides: ['total_cents' => '12500'])));
        self::assertNotSame([], $this->validator->validate(OrderPayloads::valid(overrides: ['total_cents' => 125.0])));
    }

    public function testRejectsATotalThatDoesNotMatchTheLines(): void
    {
        $errors = $this->validator->validate(OrderPayloads::valid(overrides: ['total_cents' => 1]));

        self::assertSame(['total_cents (1) does not match the sum of the lines (12500)'], $errors);
    }

    public function testRejectsTooManyLines(): void
    {
        $lines = array_fill(0, OrderPayloadValidator::MAX_LINES + 1, ['sku' => 'A', 'quantity' => 1, 'unit_price_cents' => 1]);
        $payload = OrderPayloads::valid(overrides: ['lines' => $lines, 'total_cents' => count($lines)]);

        self::assertNotSame([], $this->validator->validate($payload));
    }

    public function testRejectsUnknownStatusBadEmailAndBadDate(): void
    {
        $errors = $this->validator->validate(OrderPayloads::valid(overrides: [
            'status' => 'stolen',
            'customer_email' => 'not-an-email',
            'placed_at' => 'yesterday',
        ]));

        self::assertCount(3, $errors);
    }

    public function testRejectsANonObjectPayload(): void
    {
        self::assertSame(['order must be an object'], $this->validator->validate('nope'));
    }
}
