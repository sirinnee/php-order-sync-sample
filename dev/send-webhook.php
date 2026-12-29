<?php

declare(strict_types=1);

// Sends a correctly signed test webhook to a local server:
//   php -S 127.0.0.1:8080 -t public        (in another terminal)
//   php dev/send-webhook.php shopify

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Webhook\WebhookVerifier;

$channel = $argv[1] ?? 'shopify';
$secret = getenv('WEBHOOK_SECRET');
if (!is_string($secret) || $secret === '') {
    fwrite(STDERR, "Set WEBHOOK_SECRET first.\n");
    exit(1);
}

$body = json_encode(['event' => 'order.created'], JSON_THROW_ON_ERROR);
$handle = curl_init('http://127.0.0.1:8080/webhooks/' . rawurlencode($channel));
if ($handle === false) {
    exit(1);
}
curl_setopt_array($handle, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Signature: ' . WebhookVerifier::sign($secret, time(), $body),
        'X-Delivery-Id: ' . bin2hex(random_bytes(12)),
    ],
]);
$response = curl_exec($handle);
echo curl_getinfo($handle, CURLINFO_RESPONSE_CODE), ' ', is_string($response) ? $response : '', "\n";
