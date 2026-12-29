<?php

declare(strict_types=1);

namespace App\Pipeline;

use App\Domain\OrderStatus;

/**
 * Allow-list validation of an order coming from a marketplace.
 *
 * Every field is checked for type, length and format before it gets anywhere near
 * the database. Identifiers only accept a small safe character set; anything else
 * (quotes, semicolons, control characters...) is rejected rather than "cleaned".
 */
final class OrderPayloadValidator
{
    public const MAX_LINES = 200;
    public const MAX_QUANTITY = 10_000;
    public const MAX_AMOUNT_CENTS = 100_000_000; // 1,000,000.00

    private const ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';
    private const SKU_PATTERN = '/^[A-Za-z0-9._\/-]{1,64}$/';
    private const CURRENCY_PATTERN = '/^[A-Z]{3}$/';

    /** @return list<string> human-readable problems; empty means valid */
    public function validate(mixed $payload): array
    {
        if (!is_array($payload)) {
            return ['order must be an object'];
        }

        $errors = [];
        $this->checkPattern($payload, 'id', self::ID_PATTERN, $errors);
        $this->checkPattern($payload, 'currency', self::CURRENCY_PATTERN, $errors);

        $status = $payload['status'] ?? null;
        if (!is_string($status) || OrderStatus::tryFrom($status) === null) {
            $errors[] = 'status is not a known order status';
        }

        $total = $payload['total_cents'] ?? null;
        if (!$this->isAmount($total)) {
            $errors[] = 'total_cents must be an integer between 0 and ' . self::MAX_AMOUNT_CENTS;
        }

        $email = $payload['customer_email'] ?? null;
        if ($email !== null && (!is_string($email) || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = 'customer_email is not a valid email address';
        }

        $placedAt = $payload['placed_at'] ?? null;
        if (!is_string($placedAt) || \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $placedAt) === false) {
            $errors[] = 'placed_at must be an ISO-8601 date-time with offset';
        }

        $lines = $payload['lines'] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || $lines === [] || count($lines) > self::MAX_LINES) {
            $errors[] = 'lines must be a list of 1 to ' . self::MAX_LINES . ' items';

            return $errors;
        }

        $sum = 0;
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                $errors[] = "lines[$index] must be an object";
                continue;
            }
            $sku = $line['sku'] ?? null;
            if (!is_string($sku) || preg_match(self::SKU_PATTERN, $sku) !== 1) {
                $errors[] = "lines[$index].sku has an invalid format";
            }
            $quantity = $line['quantity'] ?? null;
            if (!is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                $errors[] = "lines[$index].quantity must be an integer between 1 and " . self::MAX_QUANTITY;
                continue;
            }
            $price = $line['unit_price_cents'] ?? null;
            if (!$this->isAmount($price)) {
                $errors[] = "lines[$index].unit_price_cents must be an integer between 0 and " . self::MAX_AMOUNT_CENTS;
                continue;
            }
            /** @var int $price */
            $sum += $quantity * $price;
        }

        if ($errors === [] && $sum !== $total) {
            $errors[] = sprintf('total_cents (%d) does not match the sum of the lines (%d)', $total, $sum);
        }

        return $errors;
    }

    /**
     * @param array<mixed> $payload
     * @param list<string> $errors
     */
    private function checkPattern(array $payload, string $field, string $pattern, array &$errors): void
    {
        $value = $payload[$field] ?? null;
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            $errors[] = "$field has an invalid format";
        }
    }

    private function isAmount(mixed $value): bool
    {
        return is_int($value) && $value >= 0 && $value <= self::MAX_AMOUNT_CENTS;
    }
}
