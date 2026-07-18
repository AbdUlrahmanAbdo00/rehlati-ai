<?php

namespace App\Services\Recommendations;

use App\Enums\RecommendationInteractionType;
use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use Illuminate\Support\Str;
use InvalidArgumentException;

class InteractionService
{
    public function record(
        User $user,
        ?Place $place,
        string $type,
        ?string $source = null,
        array $metadata = [],
        array $context = []
    ): UserInteraction {
        if (! in_array($type, RecommendationInteractionType::values(), true)) {
            throw new InvalidArgumentException("Unsupported interaction type [{$type}].");
        }

        if ($type !== RecommendationInteractionType::Search->value && $place === null) {
            throw new InvalidArgumentException("place is required for interaction type [{$type}].");
        }

        $eventUuid = $context['event_uuid'] ?? (string) Str::uuid();
        $existing = UserInteraction::query()->where('event_uuid', $eventUuid)->first();

        if ($existing !== null) {
            if ((int) $existing->user_id !== (int) $user->id
                || (int) ($existing->place_id ?? 0) !== (int) ($place?->id ?? 0)
                || $existing->interaction_type !== $type
                || (isset($context['recommendation_request_id'])
                    && (int) $existing->recommendation_request_id !== (int) $context['recommendation_request_id'])
                || (isset($context['recommendation_result_id'])
                    && (int) $existing->recommendation_result_id !== (int) $context['recommendation_result_id'])) {
                throw new InvalidArgumentException("event_uuid [{$eventUuid}] is already used by another interaction.");
            }

            return $existing->loadMissing(['user', 'place']);
        }

        $occurredAt = $context['occurred_at'] ?? now();

        $interaction = UserInteraction::create([
            'event_uuid' => $eventUuid,
            'user_id' => $user->id,
            'place_id' => $place?->id,
            'recommendation_request_id' => $context['recommendation_request_id'] ?? null,
            'recommendation_result_id' => $context['recommendation_result_id'] ?? null,
            'impression_batch_id' => $context['impression_batch_id'] ?? null,
            'interaction_type' => $type,
            'action' => $this->legacyActionForType($type),
            'source' => $source,
            'weight' => $this->getWeightForType($type),
            'weight_version' => config('recommendations.interaction_weights_version'),
            'metadata' => $metadata,
            'duration_ms' => $context['duration_ms'] ?? null,
            'occurred_at' => $occurredAt,
            'duration_seconds' => isset($context['duration_ms'])
                ? min(65535, (int) ceil($context['duration_ms'] / 1000))
                : ($context['duration_seconds'] ?? null),
            'session_id' => $context['session_id'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $interaction->fresh(['user', 'place']);
    }

    public function recordOnceWithin(
        User $user,
        ?Place $place,
        string $type,
        string $source,
        array $metadata = [],
        array $context = [],
        int $windowMinutes = 15,
        array $metadataKeys = []
    ): UserInteraction {
        if (! empty($context['event_uuid'])) {
            return $this->record($user, $place, $type, $source, $metadata, $context);
        }

        $query = UserInteraction::query()
            ->where('user_id', $user->id)
            ->where('place_id', $place?->id)
            ->where('interaction_type', $type)
            ->where('source', $source)
            ->where('created_at', '>=', now()->subMinutes($windowMinutes));

        if (! empty($context['session_id'])) {
            $query->where('session_id', $context['session_id']);
        }

        $existing = $query->latest('id')->get()->first(function (UserInteraction $interaction) use ($metadata, $metadataKeys): bool {
            foreach ($metadataKeys as $key) {
                if (data_get($interaction->metadata, $key) !== data_get($metadata, $key)) {
                    return false;
                }
            }

            return true;
        });

        return $existing ?? $this->record($user, $place, $type, $source, $metadata, $context);
    }

    public function getWeightForType(string $type): float
    {
        $weights = RecommendationInteractionType::defaultWeights();
        if (! array_key_exists($type, $weights)) {
            throw new InvalidArgumentException("Interaction weight is not configured for [{$type}].");
        }

        return $weights[$type];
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
            RecommendationInteractionType::FavoriteRemove->value,
            RecommendationInteractionType::ItineraryRemove->value => 'remove',
            RecommendationInteractionType::NotInterested->value => 'skip',
            default => 'view',
        };
    }
}
