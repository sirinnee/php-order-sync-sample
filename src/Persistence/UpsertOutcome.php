<?php

declare(strict_types=1);

namespace App\Persistence;

enum UpsertOutcome: string
{
    case Inserted = 'inserted';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
}
