<?php

declare(strict_types=1);

// Local stand-in for a marketplace API:  php -S 127.0.0.1:8081 dev/mock-marketplace.php
// Serves tests/fixtures/marketplace-orders.json, which includes one hostile order on purpose.

$expected = 'Bearer ' . (getenv('MARKETPLACE_TOKEN') ?: 'dev-token');
$given = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

header('Content-Type: application/json');
if (!hash_equals($expected, is_string($given) ? $given : '')) {
    http_response_code(401);
    echo '{"error":"unauthorized"}';

    return;
}

readfile(dirname(__DIR__) . '/tests/fixtures/marketplace-orders.json');
