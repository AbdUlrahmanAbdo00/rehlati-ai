<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'chat_session_id' => $this->chat_session_id,
            'role'            => $this->role,
            'message_type'    => $this->message_type,
            'content'         => $this->content,
            'place_id'        => $this->place_id,
            'itinerary_id'    => $this->itinerary_id,
            'metadata'        => $this->metadata,
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
        ];
    }
}
