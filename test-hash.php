#!/usr/bin/env php
<?php

/**
 * Test script to generate correct idempotency hash for testing
 */

$secretToken = 'test-secret-token-12345';
$method = 'POST';
$path = 'api/v1/orders';
$body = [
    'items' => [
        ['product_id' => 1, 'quantity' => 2]
    ],
    'user_id' => 1
];

// Sort body keys
ksort($body);

$payload = json_encode([
    'token' => $secretToken,
    'request' => [
        'method' => $method,
        'path' => $path,
        'body' => $body,
    ]
]);

$hash = hash('sha256', $payload);

echo "Payload: $payload\n";
echo "Hash: $hash\n\n";

// Test with curl
echo "Test Command:\n";
echo "curl -X POST http://localhost:8000/api/v1/orders \\\n";
echo "  -H \"Content-Type: application/json\" \\\n";
echo "  -H \"Accept: application/json\" \\\n";
echo "  -H \"X-User-Id: 1\" \\\n";
echo "  -H \"Idempotency-Key: $hash\" \\\n";
echo "  -d '{\"items\":[{\"product_id\":1,\"quantity\":2}],\"user_id\":1}'\n";
