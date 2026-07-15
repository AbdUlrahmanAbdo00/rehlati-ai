<?php

namespace App\Services\AI;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use Illuminate\Support\Collection;

class AIService
{
    /**
     * Generate an assistant reply based on session context and recent messages.
     *
     * @param  Collection<int, ChatMessage>|array<int, ChatMessage>  $messages
     */
    public function generateResponse(ChatSession $session, Collection|array $messages): string
    {
        $history = collect($messages);

        $lastUserMessage = $history
            ->where('role', 'user')
            ->sortByDesc('created_at')
            ->first();

        $content = $lastUserMessage?->content ?? '';

        if ($session->language === 'ar') {
            return 'شكراً على رسالتك. أنا مساعد رحلاتي AI وسأساعدك في التخطيط لرحلتك. بخصوص سؤالك: ' . $content;
        }

        return 'Thank you for your message. I am the Rehlati AI assistant and I will help you plan your trip. Regarding your question: ' . $content;
    }
}
