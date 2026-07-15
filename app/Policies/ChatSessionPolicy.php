<?php

namespace App\Policies;

use App\Models\ChatSession;
use App\Models\User;

class ChatSessionPolicy
{
    public function view(User $user, ChatSession $session): bool
    {
        return $session->user_id === $user->id;
    }

    public function delete(User $user, ChatSession $session): bool
    {
        return $session->user_id === $user->id;
    }
}
