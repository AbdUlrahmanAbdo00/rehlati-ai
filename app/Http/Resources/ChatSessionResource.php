<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'user_id'         => $this->user_id,
            'title'           => $this->title,
            'language'        => $this->language,
            'status'          => $this->status,
            'source'          => $this->source,
            'last_message_at' => $this->last_message_at,
            'messages_count'  => $this->messages_count,
            'metadata'        => $this->metadata,
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
        ];
    }
}
