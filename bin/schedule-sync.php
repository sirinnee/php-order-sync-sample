#!/usr/bin/env php
<?php

declare(strict_types=1);

// Cron entry point, e.g. every 5 minutes:
//   */5 * * * * php /srv/order-sync/bin/schedule-sync.php shopify amazon ebay
//
// Only queues work; the workers do it. Safe to run often: the dedupe key keeps
// at most one waiting sync job per channel.

use App\Application;
use App\Sync\SyncOrdersHandler;

require __DIR__ . '/bootstrap.php';

$channels = array_slice($argv, 1);
if ($channels === []) {
    fwrite(STDERR, "Usage: schedule-sync.php <channel> [<channel>...]\n");
    exit(64);
}

$app = Application::fromEnvironment();
foreach ($channels as $channel) {
    if (preg_match('/^[a-z0-9_]{1,32}$/', $channel) !== 1) {
        fwrite(STDERR, "Invalid channel name.\n");
        exit(65);
    }
    $id = $app->queue->push(SyncOrdersHandler::TYPE, ['channel' => $channel], dedupeKey: SyncOrdersHandler::dedupeKey($channel));
    $app->logger->info('Sync scheduled', ['channel' => $channel, 'queued' => $id !== null]);
}
