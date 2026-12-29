<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Never print errors to the output; they go to the log only.
ini_set('display_errors', '0');
error_reporting(E_ALL);

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
