<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full detail resource — single-place endpoint.
 * Includes all relations needed by the UI.
 */
class PlaceDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                        => $this->id,
            'name_ar'                   => $this->name_ar,
            'name_en'                   => $this->name_en,
            'short_description_ar'      => $this->short_description_ar,
            'description_ar'            => $this->description_ar,
            'description_en'            => $this->description_en,
            'governorate'               => $this->governorate,
            'city'                      => $this->city,
            'area_type'                 => $this->area_type,
            'latitude'                  => $this->latitude,
            'longitude'                 => $this->longitude,
            'distance_to_center_km'     => $this->distance_to_center_km,
            'category'                  => $this->category,
            'sub_category'              => $this->sub_category,
            'sub_category_ar'           => $this->sub_category_ar,
            'cultural_vibe'             => $this->cultural_vibe,
            'budget_tier'               => $this->budget_tier,
            'average_budget_syp_min'    => $this->average_budget_syp_min,
            'average_budget_syp_max'    => $this->average_budget_syp_max,
            'duration_min_minutes'      => $this->duration_min_minutes,
            'duration_max_minutes'      => $this->duration_max_minutes,
            'best_seasons'              => $this->best_seasons,
            'best_time_of_day'          => $this->best_time_of_day,
            'physical_difficulty'       => $this->physical_difficulty,
            'has_live_events'           => $this->has_live_events,
            'outdoor_seating'           => $this->outdoor_seating,
            'has_restroom'              => $this->has_restroom,
            'popularity_score'          => $this->popularity_score,
            'safety_status'             => $this->safety_status,
            'google_rating'             => $this->google_rating,
            'google_reviews_count'      => $this->google_reviews_count,
            'phone'                     => $this->phone,
            'website'                   => $this->website,
            'ai_recommendation_reason'  => $this->ai_recommendation_reason,
            'ai_recommendation_triggers'=> $this->ai_recommendation_triggers,
            'scores'                    => $this->scores,
            'group_suitability'         => $this->group_suitability,
            'average_rating'            => $this->averageRating(),

            // Relations
            'images'        => PlaceImageResource::collection($this->whenLoaded('images')),
            'tags'          => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($t) => [
                'tag'      => $t->tag,
                'tag_type' => $t->tag_type,
            ])),
            'demographics'  => $this->whenLoaded('demographics'),
            'opening_hours' => $this->whenLoaded('openingHours', fn () => $this->openingHours->map(fn ($h) => [
                'day'       => $h->day_of_week,
                'opens_at'  => $h->opens_at,
                'closes_at' => $h->closes_at,
                'is_closed' => $h->is_closed,
                'raw_text'  => $h->raw_text,
            ])),
            'ai_tips'       => $this->whenLoaded('aiTips'),
        ];
    }
}
