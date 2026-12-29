#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Long-running worker (run several under systemd or supervisord):
 *   php bin/worker.php --queue=default --max-jobs=500
 * --once processes jobs until the queue is empty, then exits (handy in cron or CI).
 */

use App\Application;

require __DIR__ . '/bootstrap.php';

$options = getopt('', ['queue::', 'max-jobs::', 'once']) ?: [];
$queue = is_string($options['queue'] ?? null) ? $options['queue'] : 'default';
$maxJobs = is_string($options['max-jobs'] ?? null) ? max(0, (int) $options['max-jobs']) : 0;
$once = array_key_exists('once', $options);

$app = Application::fromEnvironment();
$worker = $app->worker();

if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = static fn () => $worker->stop();
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

$workerId = gethostname() . ':' . getmypid();
$done = $worker->run($queue, $workerId, $maxJobs, stopWhenEmpty: $once);
$app->logger->info('Worker stopped', ['worker' => $workerId, 'jobs' => $done]);
