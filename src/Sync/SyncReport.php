<?php

declare(strict_types=1);

namespace App\Sync;

use App\Persistence\UpsertOutcome;

final class SyncReport
{
    public int $pages = 0;
    public int $inserted = 0;
    public int $updated = 0;
    public int $unchanged = 0;
    public int $rejected = 0;
    public bool $continued = false;

    public function count(UpsertOutcome $outcome): void
    {
        match ($outcome) {
            UpsertOutcome::Inserted => ++$this->inserted,
            UpsertOutcome::Updated => ++$this->updated,
            UpsertOutcome::Unchanged => ++$this->unchanged,
        };
    }

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return [
            'pages' => $this->pages,
            'inserted' => $this->inserted,
            'updated' => $this->updated,
            'unchanged' => $this->unchanged,
            'rejected' => $this->rejected,
            'continued' => $this->continued,
        ];
    }
}
