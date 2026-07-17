<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'title'       => $this->title,
            'governorate' => $this->governorate,
            'city'        => $this->city,
            'trip_type'   => $this->trip_type,
            'budget_tier' => $this->budget_tier,
            'language'    => $this->language,
            'status'      => $this->status,
            'source'      => $this->source,
            'summary'     => $this->summary,
            'start_date'  => $this->start_date?->format('Y-m-d'),
            'end_date'    => $this->end_date?->format('Y-m-d'),
            'is_public'   => $this->is_public,
            'items_count' => $this->items_count ?? $this->whenLoaded('items', fn () => $this->items->count()),
            'created_at'  => $this->created_at,
            'updated_at'  => $this->updated_at,
        ];
    }
}
