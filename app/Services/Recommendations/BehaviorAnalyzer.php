<?php

namespace App\Services\Recommendations;

use App\Enums\RecommendationInteractionType;
use App\Models\UserInteraction;
use Illuminate\Support\Collection;

class BehaviorAnalyzer
{
    private const SCORE_MAP = [
        'history' => 'history_score',
        'nature' => 'nature_score',
        'family' => 'family_score',
        'romantic' => 'romantic_score',
        'culture' => 'culture_score',
        'food' => 'food_score',
        'shopping' => 'shopping_score',
        'photography' => 'photography_score',
        'adventure' => 'adventure_score',
        'crowdedness' => 'crowdedness_score',
    ];

    public function analyze(int $userId): array
    {
        $interactions = UserInteraction::query()
            ->where('user_id', $userId)
            ->with('place:id,scores')
            ->orderByDesc('created_at')
            ->get();

        $totals = array_fill_keys(array_keys(self::SCORE_MAP), 0.0);
        $weightTotals = array_fill_keys(array_keys(self::SCORE_MAP), 0.0);

        foreach ($interactions as $interaction) {
            $type = $this->resolveType((string) ($interaction->interaction_type ?? $interaction->action ?? ''));
            $weight = $this->resolveWeight($interaction, $type);
            $scores = $interaction->place?->scores ?? [];

            foreach (self::SCORE_MAP as $profileKey => $scoreKey) {
                $placeScore = $scores[$scoreKey] ?? 0;
                $placeScore = is_numeric($placeScore) ? (float) $placeScore : 0.0;

                $totals[$profileKey] += $weight * $placeScore;
                $weightTotals[$profileKey] += abs($weight);
            }
        }

        $profile = [];
        foreach ($totals as $key => $sum) {
            $divisor = $weightTotals[$key] > 0 ? $weightTotals[$key] : 1.0;
            $profile[$key] = round($sum / $divisor, 2);
        }

        $sorted = collect($profile)
            ->sortDesc()
            ->keys()
            ->values()
            ->take(3)
            ->all();

        return [
            'user_id' => $userId,
            'behavior_profile' => $profile,
            'top_interests' => $sorted,
            'interactions_count' => $interactions->count(),
        ];
    }

    private function resolveType(string $type): string
    {
        return $type !== '' ? ($this->legacyTypeMap()[$type] ?? $type) : RecommendationInteractionType::Search->value;
    }

    private function resolveWeight(UserInteraction $interaction, string $type): float
    {
        if ($interaction->weight !== null) {
            return (float) $interaction->weight;
        }

        return RecommendationInteractionType::defaultWeights()[$type]
            ?? ($this->legacyWeight($interaction->action ?? null));
    }

    private function legacyWeight(?string $action): float
    {
        return match ($action) {
            'view' => 1.0,
            'save' => 3.0,
            'skip' => -1.0,
            'select' => 5.0,
            'remove' => -3.0,
            'share' => 4.0,
            default => 0.0,
        };
    }

    private function legacyTypeMap(): array
    {
        return [
            'view' => RecommendationInteractionType::PlaceView->value,
            'save' => RecommendationInteractionType::FavoriteAdd->value,
            'skip' => RecommendationInteractionType::RecommendationSkip->value,
            'select' => RecommendationInteractionType::PlaceClick->value,
            'remove' => RecommendationInteractionType::FavoriteRemove->value,
            'share' => RecommendationInteractionType::Share->value,
        ];
    }
}
