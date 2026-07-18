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
    case FavoriteAdd = 'favorite_add';
    case FavoriteRemove = 'favorite_remove';
    case ReviewCreate = 'review_create';
    case RatingCreate = 'rating_create';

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
        return [
            self::PlaceView->value => 1.0,
            self::PlaceClick->value => 2.0,
            self::RecommendationView->value => 0.5,
            self::RecommendationClick->value => 4.0,
            self::RecommendationSkip->value => -2.0,
            self::Search->value => 1.0,
            self::Share->value => 3.0,
            self::ItineraryAdd->value => 5.0,
            self::FavoriteAdd->value => 8.0,
            self::FavoriteRemove->value => -5.0,
            self::ReviewCreate->value => 6.0,
            self::RatingCreate->value => 10.0,
        ];
    }
}
