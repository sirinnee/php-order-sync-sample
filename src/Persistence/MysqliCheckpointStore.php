<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Database\Connection;

final class MysqliCheckpointStore implements CheckpointStore
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function cursorFor(string $channel): ?string
    {
        $row = $this->db->fetchOne('SELECT cursor_value FROM sync_checkpoints WHERE channel = ?', [$channel]);
        $cursor = $row['cursor_value'] ?? null;

        return is_string($cursor) ? $cursor : null;
    }

    public function save(string $channel, ?string $cursor): void
    {
        $this->db->execute(
            'INSERT INTO sync_checkpoints (channel, cursor_value) VALUES (?, ?)'
            . ' ON DUPLICATE KEY UPDATE cursor_value = VALUES(cursor_value)',
            [$channel, $cursor],
        );
    }
}
