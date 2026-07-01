<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List-level resource — used in paginated index responses.
 * Only includes fields needed for cards/previews.
 */
class PlaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                       => $this->id,
            'name_ar'                  => $this->name_ar,
            'name_en'                  => $this->name_en,
            'short_description_ar'     => $this->short_description_ar,
            'governorate'              => $this->governorate,
            'city'                     => $this->city,
            'category'                 => $this->category,
            'sub_category'             => $this->sub_category,
            'sub_category_ar'          => $this->sub_category_ar,
            'cultural_vibe'            => $this->cultural_vibe,
            'budget_tier'              => $this->budget_tier,
            'duration_min_minutes'     => $this->duration_min_minutes,
            'duration_max_minutes'     => $this->duration_max_minutes,
            'best_time_of_day'         => $this->best_time_of_day,
            'physical_difficulty'      => $this->physical_difficulty,
            'popularity_score'         => $this->popularity_score,
            'safety_status'            => $this->safety_status,
            'google_rating'            => $this->google_rating,
            'google_reviews_count'     => $this->google_reviews_count,
            'latitude'                 => $this->latitude,
            'longitude'                => $this->longitude,
            'ai_recommendation_reason' => $this->ai_recommendation_reason,
            'main_image'               => $this->whenLoaded('images', function () {
                $main = $this->images->firstWhere('is_main_image', true) ?? $this->images->first();
                return $main ? new PlaceImageResource($main) : null;
            }),
        ];
    }
}
