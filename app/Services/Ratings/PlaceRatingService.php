<?php

namespace App\Services\Ratings;

use App\Enums\RecommendationInteractionType;
use App\Models\Place;
use App\Models\PlaceRating;
use App\Models\User;
use App\Services\Recommendations\InteractionService;
use Illuminate\Support\Facades\DB;

class PlaceRatingService
{
    public function __construct(private readonly InteractionService $interactionService) {}

    public function upsert(User $user, Place $place, array $data): PlaceRating
    {
        return DB::transaction(function () use ($user, $place, $data): PlaceRating {
            $existing = PlaceRating::query()
                ->where('user_id', $user->id)
                ->where('place_id', $place->id)
                ->first();
            $oldReview = $existing?->review_text;

            $rating = PlaceRating::updateOrCreate(
                ['user_id' => $user->id, 'place_id' => $place->id],
                [
                    'rating' => $data['rating'],
                    'review_text' => $data['review_text'] ?? null,
                    'visited_at' => $data['visited_at'] ?? null,
                ]
            );

            $context = array_filter(['event_uuid' => $data['event_uuid'] ?? null]);
            $this->interactionService->record(
                $user,
                $place,
                RecommendationInteractionType::RatingCreate->value,
                'ratings.upsert',
                ['rating' => $rating->rating, 'rating_id' => $rating->id],
                $context
            );

            if ($rating->review_text !== null && trim($rating->review_text) !== '' && $rating->review_text !== $oldReview) {
                $this->interactionService->record(
                    $user,
                    $place,
                    RecommendationInteractionType::ReviewCreate->value,
                    'ratings.upsert',
                    ['rating_id' => $rating->id]
                );
            }

            $place->recalculateCombinedRating();

            return $rating->fresh();
        });
    }

    public function delete(User $user, Place $place): bool
    {
        return DB::transaction(function () use ($user, $place): bool {
            $deleted = PlaceRating::query()
                ->where('user_id', $user->id)
                ->where('place_id', $place->id)
                ->delete() > 0;

            if ($deleted) {
                $place->recalculateCombinedRating();
            }

            return $deleted;
        });
    }
}
