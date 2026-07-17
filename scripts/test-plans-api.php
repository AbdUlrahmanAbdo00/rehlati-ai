<?php

/**
 * Manual integration test for Plans API.
 * Run: php scripts/test-plans-api.php
 * Requires: MySQL running + migrations applied + php artisan serve
 */

$baseUrl = getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000/api';

function request(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 60,
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $response = curl_exec($ch);
    $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        throw new RuntimeException("cURL error: {$error}");
    }

    return [
        'status' => $status,
        'body'   => json_decode($response, true),
        'raw'    => $response,
    ];
}

function assertStatus(array $response, int $expected, string $label): void
{
    if ($response['status'] !== $expected) {
        throw new RuntimeException("{$label}: expected HTTP {$expected}, got {$response['status']}. Body: {$response['raw']}");
    }
    echo "  ✓ {$label} ({$response['status']})\n";
}

function assertTrue(bool $condition, string $label): void
{
    if (! $condition) {
        throw new RuntimeException("Assertion failed: {$label}");
    }
    echo "  ✓ {$label}\n";
}

echo "=== Plans API Integration Test ===\n";
echo "Base URL: {$baseUrl}\n\n";

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::first()
    ?? App\Models\User::factory()->create(['email' => 'plans-api-test@example.com']);

$place = App\Models\Place::query()->first()
    ?? App\Models\Place::factory()->create();

$token = auth('api')->login($user);
echo "User #{$user->id}, Place #{$place->id}\n\n";

echo "1. Create plan\n";
$create = request('POST', "{$baseUrl}/plans", [
    'title'       => 'خطة اختبار',
    'governorate' => 'Damascus',
    'city'        => 'Damascus',
    'trip_type'   => 'solo',
    'budget_tier' => 'medium',
    'items'       => [
        [
            'place_id'                => $place->id,
            'day_number'              => 1,
            'visit_order'             => 1,
            'start_time'              => '09:00',
            'end_time'                => '11:00',
            'estimated_visit_minutes' => 120,
            'notes'                   => 'اختبار',
        ],
    ],
], $token);
assertStatus($create, 201, 'POST /plans');
$planId = $create['body']['data']['id'];
assertTrue(($create['body']['data']['status'] ?? '') === 'draft', 'status is draft');

echo "\n2. List plans\n";
$list = request('GET', "{$baseUrl}/plans", null, $token);
assertStatus($list, 200, 'GET /plans');

echo "\n3. Show plan\n";
$show = request('GET', "{$baseUrl}/plans/{$planId}", null, $token);
assertStatus($show, 200, 'GET /plans/{id}');
assertTrue(count($show['body']['data']['items'] ?? []) === 1, 'has 1 item');

echo "\n4. Update plan (full replace items)\n";
$update = request('PUT', "{$baseUrl}/plans/{$planId}", [
    'title' => 'خطة محدثة',
    'items' => [
        [
            'place_id'    => $place->id,
            'day_number'  => 1,
            'visit_order' => 1,
            'start_time'  => '10:00',
            'end_time'    => '12:00',
        ],
        [
            'place_id'    => $place->id,
            'day_number'  => 1,
            'visit_order' => 2,
            'start_time'  => '13:00',
            'end_time'    => '15:00',
        ],
    ],
], $token);
assertStatus($update, 200, 'PUT /plans/{id}');
assertTrue(count($update['body']['data']['items'] ?? []) === 2, 'items fully replaced to 2');

echo "\n5. Duplicate\n";
$dup = request('POST', "{$baseUrl}/plans/{$planId}/duplicate", [], $token);
assertStatus($dup, 201, 'POST /plans/{id}/duplicate');
assertTrue(str_starts_with($dup['body']['data']['title'] ?? '', 'Copy of'), 'title prefixed');
$dupId = $dup['body']['data']['id'];

echo "\n6. Share\n";
$share = request('POST', "{$baseUrl}/plans/{$planId}/share", [], $token);
assertStatus($share, 200, 'POST /plans/{id}/share');
assertTrue(! empty($share['body']['data']['share_url']), 'share_url present');

echo "\n7. Export PDF\n";
$ch = curl_init("{$baseUrl}/plans/{$planId}/export/pdf");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/pdf',
        'Authorization: Bearer ' . $token,
    ],
    CURLOPT_TIMEOUT => 60,
]);
$pdfBody = curl_exec($ch);
$pdfStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);
assertTrue($pdfStatus === 200, "PDF export HTTP 200 (got {$pdfStatus})");
assertTrue(str_starts_with((string) $pdfBody, '%PDF'), 'response is PDF');
echo "  ✓ content-type: {$contentType}\n";

echo "\n8. Delete\n";
$delete = request('DELETE', "{$baseUrl}/plans/{$planId}", null, $token);
assertStatus($delete, 200, 'DELETE /plans/{id}');
request('DELETE', "{$baseUrl}/plans/{$dupId}", null, $token);

echo "\n=== ALL TESTS PASSED ===\n";
