<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Database\Migrator;
use App\Tests\Fakes\InMemoryLogger;

final class MigratorTest extends DatabaseTestCase
{
    public function testRunningAgainChangesNothing(): void
    {
        $migrator = new Migrator($this->db, dirname(__DIR__, 2) . '/migrations', new InMemoryLogger());

        self::assertSame([], $migrator->migrate());
    }
}
