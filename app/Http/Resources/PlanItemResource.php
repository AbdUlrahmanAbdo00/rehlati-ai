<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                        => $this->id,
            'place_id'                  => $this->place_id,
            'day_number'                => $this->day_number,
            'visit_order'               => $this->visit_order,
            'planned_date'              => $this->planned_date?->format('Y-m-d'),
            'start_time'                => $this->start_time ? substr((string) $this->start_time, 0, 5) : null,
            'end_time'                  => $this->end_time ? substr((string) $this->end_time, 0, 5) : null,
            'estimated_visit_minutes'   => $this->estimated_visit_minutes,
            'estimated_arrival'         => $this->estimated_arrival ? substr((string) $this->estimated_arrival, 0, 5) : null,
            'transit_minutes_from_prev' => $this->transit_minutes_from_prev,
            'notes'                     => $this->notes,
            'is_locked'                 => $this->is_locked,
            'metadata'                  => $this->metadata,
            'place'                     => $this->whenLoaded('place', function () {
                return [
                    'id'       => $this->place->id,
                    'name_ar'  => $this->place->name_ar,
                    'name_en'  => $this->place->name_en,
                    'city'     => $this->place->city,
                    'category' => $this->place->category,
                ];
            }),
        ];
    }
}
