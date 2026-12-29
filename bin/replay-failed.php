#!/usr/bin/env php
<?php

declare(strict_types=1);

/* Puts one dead-lettered job back on its queue:  php bin/replay-failed.php <failed_job_id> */

use App\Application;

require __DIR__ . '/bootstrap.php';

$id = filter_var($argv[1] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false) {
    fwrite(STDERR, "Usage: replay-failed.php <failed_job_id>\n");
    exit(64);
}

$jobId = Application::fromEnvironment()->queue->replay($id);
fwrite(STDOUT, $jobId === null ? "Nothing to replay.\n" : "Queued again as job $jobId.\n");
