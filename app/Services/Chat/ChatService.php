<?php

namespace App\Services\Chat;

use App\Enums\RecommendationInteractionType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Place;
use App\Models\User;
use App\Services\AI\AIService;
use App\Services\Recommendations\InteractionService;
use Illuminate\Support\Collection;

class ChatService
{
    public function __construct(
        private readonly AIService $aiService,
        private readonly InteractionService $interactionService,
    ) {}

    public function createSession(User $user, array $data): ChatSession
    {
        return ChatSession::create([
            'user_id' => $user->id,
            'title' => $data['title'] ?? 'New Chat',
            'language' => $data['language'] ?? 'ar',
            'status' => 'active',
            'source' => $data['source'] ?? null,
            'messages_count' => 0,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    public function storeUserMessage(ChatSession $session, array $data): ChatMessage
    {
        $message = ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'user',
            'message_type' => 'text',
            'content' => $data['content'],
            'place_id' => $data['place_id'] ?? null,
            'itinerary_id' => $data['itinerary_id'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);

        $this->recordExplicitBehavior($session, $message, $data);

        return $message;
    }

    public function storeAssistantMessage(ChatSession $session, string $content, ?array $metadata = null): ChatMessage
    {
        return ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'message_type' => 'text',
            'content' => $content,
            'metadata' => $metadata,
        ]);
    }

    public function updateSession(ChatSession $session, int $messagesAdded = 1): ChatSession
    {
        $session->update([
            'last_message_at' => now(),
            'messages_count' => $session->messages_count + $messagesAdded,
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

    private function recordExplicitBehavior(ChatSession $session, ChatMessage $message, array $data): void
    {
        $action = data_get($data, 'metadata.behavior_action');
        $placeId = $data['place_id'] ?? null;

        if (! in_array($action, [
            RecommendationInteractionType::PlaceView->value,
            RecommendationInteractionType::ItineraryAdd->value,
        ], true) || $placeId === null) {
            return;
        }

        if ($action === RecommendationInteractionType::ItineraryAdd->value) {
            $itineraryId = $data['itinerary_id'] ?? null;
            $wasActuallyAdded = $itineraryId !== null
                && $session->user->itineraries()->whereKey($itineraryId)
                    ->whereHas('items', fn ($query) => $query->where('place_id', $placeId))
                    ->exists();

            if (! $wasActuallyAdded) {
                return;
            }
        }

        $place = Place::find($placeId);
        if ($place === null) {
            return;
        }

        $this->interactionService->record(
            $session->user,
            $place,
            $action,
            'chat.message',
            [
                'chat_session_id' => $session->id,
                'chat_message_id' => $message->id,
                'itinerary_id' => $data['itinerary_id'] ?? null,
            ]
        );
    }
}
