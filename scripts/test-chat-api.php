<?php

/**
 * Manual integration test for FR-07 Chat Sessions API.
 * Run: php scripts/test-chat-api.php
 */

$baseUrl = getenv('API_BASE_URL') ?: 'http://127.0.0.1:8001/api';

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
        CURLOPT_TIMEOUT        => 30,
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
    $actual = $response['status'];
    if ($actual !== $expected) {
        throw new RuntimeException("{$label}: expected HTTP {$expected}, got {$actual}. Body: {$response['raw']}");
    }
    echo "  ✓ {$label} ({$actual})\n";
}

function assertTrue(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$label}");
    }
    echo "  ✓ {$label}\n";
}

echo "=== FR-07 Chat API Integration Test ===\n";
echo "Base URL: {$baseUrl}\n\n";

// Bootstrap Laravel for JWT token generation
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::first();
if (!$user) {
    $user = App\Models\User::factory()->create([
        'email' => 'chat-api-test@example.com',
        'name'  => 'Chat API Tester',
    ]);
    echo "Created test user #{$user->id}\n";
} else {
    echo "Using existing user #{$user->id} ({$user->email})\n";
}

$otherUser = App\Models\User::where('id', '!=', $user->id)->first()
    ?? App\Models\User::factory()->create(['email' => 'chat-other@example.com']);

$token      = auth('api')->login($user);
$otherToken = auth('api')->login($otherUser);

echo "JWT token obtained\n\n";

// 1. POST /chat-sessions (defaults)
echo "1. Create chat session\n";
$create = request('POST', "{$baseUrl}/chat-sessions", [], $token);
assertStatus($create, 201, 'POST /chat-sessions');
assertTrue(($create['body']['data']['title'] ?? '') === 'New Chat', 'title defaults to New Chat');
assertTrue(($create['body']['data']['language'] ?? '') === 'ar', 'language defaults to ar');
assertTrue(($create['body']['data']['status'] ?? '') === 'active', 'status defaults to active');
assertTrue(($create['body']['data']['messages_count'] ?? -1) === 0, 'messages_count is 0');
$sessionId = $create['body']['data']['id'];

// 2. POST /chat-sessions (with title)
echo "\n2. Create chat session with title\n";
$create2 = request('POST', "{$baseUrl}/chat-sessions", [
    'title'    => 'رحلة دمشق',
    'language' => 'ar',
    'source'   => 'integration-test',
], $token);
assertStatus($create2, 201, 'POST /chat-sessions with title');
assertTrue(($create2['body']['data']['title'] ?? '') === 'رحلة دمشق', 'custom title saved');

// 3. GET /chat-sessions
echo "\n3. List chat sessions\n";
$list = request('GET', "{$baseUrl}/chat-sessions", null, $token);
assertStatus($list, 200, 'GET /chat-sessions');
assertTrue(is_array($list['body']['data'] ?? null), 'returns data array');
assertTrue(count($list['body']['data']) >= 2, 'user has at least 2 sessions');

// 4. GET /chat-sessions/{id}
echo "\n4. Show chat session\n";
$show = request('GET', "{$baseUrl}/chat-sessions/{$sessionId}", null, $token);
assertStatus($show, 200, 'GET /chat-sessions/{id}');
assertTrue(($show['body']['data']['id'] ?? null) === $sessionId, 'returns correct session');
assertTrue(!isset($show['body']['data']['messages']), 'session does not include messages');

// 5. Forbidden access to other user's session
echo "\n5. Authorization check\n";
$otherSession = App\Models\ChatSession::create([
    'user_id'  => $otherUser->id,
    'title'    => 'Other Private Session',
    'language' => 'ar',
    'status'   => 'active',
]);
$forbidden = request('GET', "{$baseUrl}/chat-sessions/{$otherSession->id}", null, $token);
assertStatus($forbidden, 403, 'GET other user session returns 403');

// 6. POST /chat-sessions/{id}/messages
echo "\n6. Send message and get AI reply\n";
$message = request('POST', "{$baseUrl}/chat-sessions/{$sessionId}/messages", [
    'content' => 'ما أفضل الأماكن في دمشق؟',
], $token);
assertStatus($message, 201, 'POST /chat-sessions/{id}/messages');
assertTrue(($message['body']['data']['user_message']['role'] ?? '') === 'user', 'user message role is user');
assertTrue(($message['body']['data']['assistant_message']['role'] ?? '') === 'assistant', 'assistant message role is assistant');
assertTrue(!empty($message['body']['data']['assistant_message']['content']), 'assistant reply has content');

// 7. role/message_type ignored from client
echo "\n7. Client cannot set role/message_type\n";
$message2 = request('POST', "{$baseUrl}/chat-sessions/{$sessionId}/messages", [
    'content'      => 'test ignore fields',
    'role'         => 'assistant',
    'message_type' => 'system',
], $token);
assertStatus($message2, 201, 'POST message with ignored fields');
assertTrue(($message2['body']['data']['user_message']['role'] ?? '') === 'user', 'role forced to user');
assertTrue(($message2['body']['data']['user_message']['message_type'] ?? '') === 'text', 'message_type forced to text');

// 8. GET /chat-sessions/{id}/messages
echo "\n8. List messages with pagination\n";
$messages = request('GET', "{$baseUrl}/chat-sessions/{$sessionId}/messages", null, $token);
assertStatus($messages, 200, 'GET /chat-sessions/{id}/messages');
assertTrue(count($messages['body']['data'] ?? []) === 4, '4 messages total (2 exchanges)');
assertTrue(isset($messages['body']['meta']), 'pagination meta present');
assertTrue(($messages['body']['data'][0]['content'] ?? '') === 'ما أفضل الأماكن في دمشق؟', 'messages ordered ASC');

// 9. Session updated after messages
echo "\n9. Session counters updated\n";
$updated = request('GET', "{$baseUrl}/chat-sessions/{$sessionId}", null, $token);
assertTrue(($updated['body']['data']['messages_count'] ?? 0) === 4, 'messages_count is 4');
assertTrue(!empty($updated['body']['data']['last_message_at']), 'last_message_at is set');

// 10. DELETE /chat-sessions/{id}
echo "\n10. Delete chat session\n";
$delete = request('DELETE', "{$baseUrl}/chat-sessions/{$sessionId}", null, $token);
assertStatus($delete, 200, 'DELETE /chat-sessions/{id}');
$gone = request('GET', "{$baseUrl}/chat-sessions/{$sessionId}", null, $token);
assertStatus($gone, 404, 'deleted session returns 404');

// Cleanup
$otherSession->delete();
App\Models\ChatSession::where('user_id', $user->id)->whereIn('title', ['New Chat', 'رحلة دمشق'])->delete();

echo "\n=== ALL TESTS PASSED ===\n";
