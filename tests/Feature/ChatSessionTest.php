<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_own_chat_sessions(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        ChatSession::create([
            'user_id' => $user->id,
            'title' => 'My Chat',
            'language' => 'ar',
            'status' => 'active',
            'last_message_at' => now()->subHour(),
        ]);

        ChatSession::create([
            'user_id' => $other->id,
            'title' => 'Other Chat',
            'language' => 'ar',
            'status' => 'active',
            'last_message_at' => now(),
        ]);

        $response = $this->getJson('/api/chat-sessions', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'My Chat');
    }

    public function test_user_can_create_chat_session_with_defaults(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/chat-sessions', [], $this->jwtHeaders($user));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'New Chat')
            ->assertJsonPath('data.language', 'ar')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.messages_count', 0);

        $this->assertDatabaseHas('chat_sessions', [
            'user_id' => $user->id,
            'title' => 'New Chat',
            'messages_count' => 0,
            'status' => 'active',
            'language' => 'ar',
        ]);
    }

    public function test_user_can_view_own_chat_session(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'Trip Chat',
            'language' => 'ar',
            'status' => 'active',
        ]);

        $this->getJson("/api/chat-sessions/{$session->id}", $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.id', $session->id)
            ->assertJsonMissingPath('data.messages');
    }

    public function test_user_cannot_view_other_users_chat_session(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Private',
            'language' => 'ar',
            'status' => 'active',
        ]);

        $this->getJson("/api/chat-sessions/{$session->id}", $this->jwtHeaders($user))
            ->assertForbidden();
    }

    public function test_user_can_delete_own_chat_session(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'Delete Me',
            'language' => 'ar',
            'status' => 'active',
        ]);

        $this->deleteJson("/api/chat-sessions/{$session->id}", [], $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('message', 'تم حذف الجلسة.');

        $this->assertDatabaseMissing('chat_sessions', ['id' => $session->id]);
    }

    public function test_user_can_list_messages_in_session(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'Messages',
            'language' => 'ar',
            'status' => 'active',
        ]);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'user',
            'message_type' => 'text',
            'content' => 'First',
        ]);

        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'message_type' => 'text',
            'content' => 'Second',
        ]);

        $response = $this->getJson("/api/chat-sessions/{$session->id}/messages", $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.0.content', 'First')
            ->assertJsonPath('data.1.content', 'Second');
    }

    public function test_user_can_send_message_and_receive_assistant_reply(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'AI Chat',
            'language' => 'ar',
            'status' => 'active',
            'messages_count' => 0,
        ]);

        $response = $this->postJson(
            "/api/chat-sessions/{$session->id}/messages",
            ['content' => 'أريد اقتراحات لرحلة'],
            $this->jwtHeaders($user)
        );

        $response->assertCreated()
            ->assertJsonPath('data.user_message.role', 'user')
            ->assertJsonPath('data.assistant_message.role', 'assistant');

        $session->refresh();
        $this->assertSame(2, $session->messages_count);
        $this->assertNotNull($session->last_message_at);
        $this->assertDatabaseCount('chat_messages', 2);
    }

    public function test_store_message_rejects_role_and_message_type_fields(): void
    {
        $user = User::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'AI Chat',
            'language' => 'ar',
            'status' => 'active',
        ]);

        $response = $this->postJson(
            "/api/chat-sessions/{$session->id}/messages",
            [
                'content' => 'Hello',
                'role' => 'assistant',
                'message_type' => 'system',
            ],
            $this->jwtHeaders($user)
        );

        $response->assertCreated()
            ->assertJsonPath('data.user_message.role', 'user')
            ->assertJsonPath('data.user_message.message_type', 'text');
    }
}
