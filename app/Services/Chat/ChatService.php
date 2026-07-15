<?php

namespace App\Services\Chat;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\AI\AIService;
use Illuminate\Support\Collection;

class ChatService
{
    public function __construct(
        private readonly AIService $aiService,
    ) {}

    public function createSession(User $user, array $data): ChatSession
    {
        return ChatSession::create([
            'user_id'        => $user->id,
            'title'          => $data['title'] ?? 'New Chat',
            'language'       => $data['language'] ?? 'ar',
            'status'         => 'active',
            'source'         => $data['source'] ?? null,
            'messages_count' => 0,
            'metadata'       => $data['metadata'] ?? null,
        ]);
    }

    public function storeUserMessage(ChatSession $session, array $data): ChatMessage
    {
        return ChatMessage::create([
            'chat_session_id' => $session->id,
            'role'            => 'user',
            'message_type'    => 'text',
            'content'         => $data['content'],
            'place_id'        => $data['place_id'] ?? null,
            'itinerary_id'    => $data['itinerary_id'] ?? null,
            'metadata'        => $data['metadata'] ?? null,
        ]);
    }

    public function storeAssistantMessage(ChatSession $session, string $content, ?array $metadata = null): ChatMessage
    {
        return ChatMessage::create([
            'chat_session_id' => $session->id,
            'role'            => 'assistant',
            'message_type'    => 'text',
            'content'         => $content,
            'metadata'        => $metadata,
        ]);
    }

    public function updateSession(ChatSession $session, int $messagesAdded = 1): ChatSession
    {
        $session->update([
            'last_message_at' => now(),
            'messages_count'  => $session->messages_count + $messagesAdded,
        ]);

        return $session->fresh();
    }

    /**
     * @param  Collection<int, ChatMessage>|array<int, ChatMessage>  $recentMessages
     */
    public function generateAssistantReply(ChatSession $session, Collection|array $recentMessages): string
    {
        return $this->aiService->generateResponse($session, $recentMessages);
    }
}
