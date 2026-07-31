<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'place_id' => $this->place_id,
            'media_type' => $this->media_type,
            'provider' => $this->provider,
            'source_url' => $this->source_url,
            'caption' => $this->caption,
            'cloudinary_public_id' => $this->cloudinary_public_id,
            'cloudinary_secure_url' => $this->cloudinary_secure_url,
            'thumbnail_url' => $this->thumbnail_url,
            'duration_seconds' => $this->duration_seconds,
            'bytes' => $this->bytes,
            'status' => $this->status,
            'failure_reason' => $this->failure_reason,
            'is_primary' => $this->is_primary,
            'sort_order' => $this->sort_order,
            'provider_meta' => $this->provider_meta,
            'uploaded_at' => $this->uploaded_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
