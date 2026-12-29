<?php

declare(strict_types=1);

namespace App\Pipeline;

use App\Domain\Order;
use App\Persistence\UpsertOutcome;

/**
 * The value that travels through the pipeline. Each stage returns a new instance
 * with its own result filled in, so a stage can never change what an earlier one did.
 */
final class OrderImport
{
    /** @param array<mixed> $payload */
    private function __construct(
        public readonly string $channel,
        public readonly array $payload,
        public readonly ?Order $order = null,
        public readonly ?UpsertOutcome $outcome = null,
    ) {
    }

    /** @param array<mixed> $payload */
    public static function fromPayload(string $channel, array $payload): self
    {
        return new self($channel, $payload);
    }

    public function withOrder(Order $order): self
    {
        return new self($this->channel, $this->payload, $order, $this->outcome);
    }

    public function withOutcome(UpsertOutcome $outcome): self
    {
        return new self($this->channel, $this->payload, $this->order, $outcome);
    }

    public function requireOrder(): Order
    {
        if ($this->order === null) {
            throw new \LogicException('The transform stage must run before this stage.');
        }

        return $this->order;
    }
}
