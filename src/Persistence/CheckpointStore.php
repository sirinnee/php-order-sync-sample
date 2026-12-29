<?php

declare(strict_types=1);

namespace App\Persistence;

interface CheckpointStore
{
    public function cursorFor(string $channel): ?string;

    public function save(string $channel, ?string $cursor): void;
}
