<?php

declare(strict_types=1);

namespace App\Tests\Fakes;

use App\Persistence\CheckpointStore;

final class InMemoryCheckpointStore implements CheckpointStore
{
    /** @var array<string, ?string> */
    public array $cursors = [];

    public function cursorFor(string $channel): ?string
    {
        return $this->cursors[$channel] ?? null;
    }

    public function save(string $channel, ?string $cursor): void
    {
        $this->cursors[$channel] = $cursor;
    }
}
