<?php

declare(strict_types=1);

namespace App\Queue;

interface JobHandler
{
    public function type(): string;

    /**
     * Throw PermanentJobFailure when retrying cannot help.
     * Any other exception is treated as temporary and the job is retried with backoff.
     */
    public function handle(Job $job): void;
}
