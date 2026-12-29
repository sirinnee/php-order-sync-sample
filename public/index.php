<?php

declare(strict_types=1);

use App\Application;
use App\Webhook\WebhookVerifier;

require dirname(__DIR__) . '/bin/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || preg_match('#^/webhooks/([^/]+)$#', $path, $m) !== 1) {
        http_response_code(404);
        echo '{"error":"not_found"}';

        return;
    }

    // Read one byte more than allowed, so an oversized body is detected without loading it all.
    $body = (string) file_get_contents('php://input', false, null, 0, WebhookVerifier::MAX_BODY_BYTES + 1);
    $headers = array_change_key_case(function_exists('getallheaders') ? (getallheaders() ?: []) : [], CASE_LOWER);
    $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';

    $response = Application::fromEnvironment()->webhookController()->handle($method, $m[1], $headers, $body);
    http_response_code($response->status);
    echo $response->json();
} catch (Throwable $e) {
    // Details go to the server log; the caller only learns that something went wrong.
    error_log('Unhandled error: ' . $e::class . ': ' . $e->getMessage());
    http_response_code(500);
    echo '{"error":"internal_error"}';
}
