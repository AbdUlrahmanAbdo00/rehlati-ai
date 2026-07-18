<?php

namespace App\Enums;

enum RecommendationInteractionType: string
{
    case PlaceView = 'place_view';
    case PlaceClick = 'place_click';
    case RecommendationView = 'recommendation_view';
    case RecommendationClick = 'recommendation_click';
    case RecommendationSkip = 'recommendation_skip';
    case Search = 'search';
    case Share = 'share';
    case ItineraryAdd = 'itinerary_add';
    case ItineraryRemove = 'itinerary_remove';
    case FavoriteAdd = 'favorite_add';
    case FavoriteRemove = 'favorite_remove';
    case ReviewCreate = 'review_create';
    case RatingCreate = 'rating_create';
    case NotInterested = 'not_interested';

    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    public static function placeRequiredValues(): array
    {
        return array_values(array_diff(self::values(), [self::Search->value]));
    }

    public static function defaultWeights(): array
    {
        return collect((array) config('recommendations.interaction_weights', []))
            ->map(static fn ($weight): float => (float) $weight)
            ->all();
    }
}
