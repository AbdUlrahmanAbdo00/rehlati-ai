<?php

namespace App\Services\Recommendations;

use App\Enums\RecommendationInteractionType;
use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use InvalidArgumentException;

class InteractionService
{
    public function record(
        User $user,
        ?Place $place,
        string $type,
        ?string $source = null,
        array $metadata = []
    ): UserInteraction {
        if (! in_array($type, RecommendationInteractionType::values(), true)) {
            throw new InvalidArgumentException("Unsupported interaction type [{$type}].");
        }

        if ($type !== RecommendationInteractionType::Search->value && $place === null) {
            throw new InvalidArgumentException("place is required for interaction type [{$type}].");
        }

        $interaction = UserInteraction::create([
            'user_id' => $user->id,
            'place_id' => $place?->id,
            'interaction_type' => $type,
            'action' => $this->legacyActionForType($type),
            'source' => $source,
            'weight' => $this->getWeightForType($type),
            'metadata' => $metadata,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $interaction->fresh(['user', 'place']);
    }

    public function getWeightForType(string $type): float
    {
        return RecommendationInteractionType::defaultWeights()[$type] ?? 0.0;
    }

    private function legacyActionForType(string $type): string
    {
        return match ($type) {
            RecommendationInteractionType::PlaceView->value,
            RecommendationInteractionType::RecommendationView->value,
            RecommendationInteractionType::Search->value => 'view',
            RecommendationInteractionType::PlaceClick->value,
            RecommendationInteractionType::RecommendationClick->value,
            RecommendationInteractionType::ItineraryAdd->value => 'select',
            RecommendationInteractionType::RecommendationSkip->value => 'skip',
            RecommendationInteractionType::Share->value => 'share',
            RecommendationInteractionType::FavoriteAdd->value,
            RecommendationInteractionType::ReviewCreate->value,
            RecommendationInteractionType::RatingCreate->value => 'save',
            RecommendationInteractionType::FavoriteRemove->value => 'remove',
            default => 'view',
        };
    }
}
