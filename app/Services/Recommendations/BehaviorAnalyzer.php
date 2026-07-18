<?php

namespace App\Services\Recommendations;

use App\Enums\RecommendationInteractionType;
use App\Models\UserInteraction;
use App\Models\UserPreference;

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
        $halfLifeDays = max(0.01, (float) config('recommendations.time_decay.half_life_days', 30));
        $maxAgeDays = max($halfLifeDays, (float) config('recommendations.time_decay.max_age_days', 180));
        $saturation = max(0.01, (float) config('recommendations.behavior_profile.confidence_signal_saturation', 20));
        $cutoff = now()->subDays($maxAgeDays);
        $baseQuery = UserInteraction::query()->where('user_id', $userId);
        $totalInteractions = (clone $baseQuery)->count();
        $interactions = $baseQuery
            ->where(function ($query) use ($cutoff): void {
                $query->where('occurred_at', '>=', $cutoff)
                    ->orWhere(function ($fallback) use ($cutoff): void {
                        $fallback->whereNull('occurred_at')->where('created_at', '>=', $cutoff);
                    });
            })
            ->with('place:id,scores')
            ->orderByDesc('occurred_at')
            ->orderByDesc('created_at')
            ->get();

        $preference = UserPreference::query()->where('user_id', $userId)->first();
        $weightVersions = $interactions
            ->map(fn (UserInteraction $interaction): string => $interaction->weight_version ?: 'legacy_unversioned')
            ->countBy()
            ->all();

        $totals = array_fill_keys(array_keys(self::SCORE_MAP), 0.0);
        $weightTotals = array_fill_keys(array_keys(self::SCORE_MAP), 0.0);
        $evidenceTotals = array_fill_keys(array_keys(self::SCORE_MAP), 0.0);
        $effectiveInteractions = 0;
        $effectiveSignalMass = 0.0;
        $summary = [
            'positive' => 0,
            'negative' => 0,
            'neutral' => 0,
            'expired' => $totalInteractions - $interactions->count(),
        ];

        foreach ($interactions as $interaction) {
            $type = $this->resolveType((string) ($interaction->interaction_type ?? $interaction->action ?? ''));
            $weight = $this->resolveWeight($interaction, $type);
            $occurredAt = $interaction->occurred_at ?? $interaction->created_at;
            $ageDays = $occurredAt ? max(0.0, $occurredAt->diffInSeconds(now()) / 86400) : 0.0;

            if ($ageDays > $maxAgeDays) {
                $summary['expired']++;

                continue;
            }

            $summary[$weight > 0 ? 'positive' : ($weight < 0 ? 'negative' : 'neutral')]++;
            $effectiveWeight = $weight * pow(0.5, $ageDays / $halfLifeDays);
            $scores = $interaction->place?->scores ?? [];

            if ($interaction->place !== null && abs($effectiveWeight) > 0.0001) {
                $effectiveInteractions++;
                $effectiveSignalMass += abs($effectiveWeight);
            }

            foreach (self::SCORE_MAP as $profileKey => $scoreKey) {
                $placeScore = $scores[$scoreKey] ?? 0;
                $placeScore = is_numeric($placeScore) ? (float) $placeScore : 0.0;

                $totals[$profileKey] += $effectiveWeight * $placeScore;
                $weightTotals[$profileKey] += abs($effectiveWeight);
                $evidenceTotals[$profileKey] += abs($effectiveWeight) * $this->normalizeScore($placeScore);
            }
        }

        $profile = [];
        $dimensions = [];
        foreach ($totals as $key => $sum) {
            $divisor = $weightTotals[$key] > 0 ? $weightTotals[$key] : 1.0;
            $score = max(-100.0, min(100.0, $sum / $divisor));
            $dimensionConfidence = 1 - exp(-$evidenceTotals[$key] / $saturation);

            $profile[$key] = round($score, 2);
            $dimensions[$key] = [
                'score' => round($score, 2),
                'confidence' => round($dimensionConfidence, 4),
                'evidence_weight' => round($evidenceTotals[$key], 4),
            ];
        }

        $topInterests = collect($profile)
            ->filter(static fn ($score): bool => (float) $score > 0)
            ->sortDesc()
            ->keys()
            ->take(3)
            ->values()
            ->all();

        $confidence = 1 - exp(-$effectiveSignalMass / $saturation);
        $minimumInteractions = max(1, (int) config('recommendations.behavior_profile.minimum_effective_interactions', 1));
        $state = $effectiveInteractions >= $minimumInteractions && collect($profile)->contains(fn ($score) => abs((float) $score) > 0.01)
            ? 'behavioral_user'
            : ($preference !== null ? 'preference_cold_start' : 'pure_cold_start');

        return [
            'user_id' => $userId,
            'user_state' => $state,
            'behavior_profile' => $profile,
            'profile_dimensions' => $dimensions,
            'preference_profile' => $this->preferenceProfile($preference),
            'top_interests' => $topInterests,
            'interactions_count' => $totalInteractions,
            'effective_interactions_count' => $effectiveInteractions,
            'confidence' => round($confidence, 4),
            'effective_signal_mass' => round($effectiveSignalMass, 4),
            'signal_summary' => $summary,
            'interaction_weights_version' => (string) config('recommendations.interaction_weights_version'),
            'weight_versions' => $weightVersions,
            'time_decay' => [
                'half_life_days' => $halfLifeDays,
                'max_age_days' => $maxAgeDays,
            ],
        ];
    }

    private function resolveType(string $type): string
    {
        return $type !== '' ? ($this->legacyTypeMap()[$type] ?? $type) : RecommendationInteractionType::Search->value;
    }

    private function resolveWeight(UserInteraction $interaction, string $type): float
    {
        if (in_array($type, [
            RecommendationInteractionType::FavoriteRemove->value,
            RecommendationInteractionType::ItineraryRemove->value,
        ], true)) {
            return 0.0;
        }

        if ($interaction->weight !== null) {
            return (float) $interaction->weight;
        }

        return (float) (config("recommendations.interaction_weights.{$type}")
            ?? config("recommendations.legacy_action_weights.{$interaction->action}", 0.0));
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

    private function preferenceProfile(?UserPreference $preference): array
    {
        if ($preference === null) {
            return [];
        }

        return [
            'Historical' => (float) $preference->w_historical,
            'Religious' => (float) $preference->w_religious,
            'Nature' => (float) $preference->w_nature,
            'Cultural_Hub' => (float) $preference->w_cultural,
            'Culinary' => (float) $preference->w_culinary,
            'Entertainment' => (float) $preference->w_entertainment,
            'Lifestyle' => (float) $preference->w_lifestyle,
            'Accommodation' => (float) $preference->w_lifestyle,
        ];
    }

    private function normalizeScore(float $value): float
    {
        return min(1.0, max(0.0, $value > 1 ? $value / 100 : $value));
    }
}
