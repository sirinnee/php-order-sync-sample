#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Application;

require __DIR__ . '/bootstrap.php';

$app = Application::fromEnvironment();
$applied = $app->migrator()->migrate();
fwrite(STDOUT, $applied === [] ? "Database is up to date.\n" : 'Applied: ' . implode(', ', $applied) . "\n");
