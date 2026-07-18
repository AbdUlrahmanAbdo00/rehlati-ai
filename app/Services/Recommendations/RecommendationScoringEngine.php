<?php

namespace App\Services\Recommendations;

use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class RecommendationScoringEngine
{
    private const SCORE_FIELDS = [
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

    private const REQUIRED_WEIGHTS = [
        'behavior_match',
        'place_quality',
        'popularity',
        'google_rating',
        'diversity_bonus',
    ];

    public function __construct(private readonly BehaviorAnalyzer $behaviorAnalyzer)
    {
    }

    /**
     * @param array{
     *   limit?: int,
     *   city?: string,
     *   governorate?: string,
     *   category?: string,
     *   budget_tier?: string,
     *   group_type?: string,
     *   lat?: float,
     *   lng?: float,
     *   radius_km?: float,
     * } $filters
     *
     * @return array{
     *   algorithm_version: string,
     *   algorithm_name: string|null,
     *   items: \Illuminate\Support\Collection<int, array{
     *     place: \App\Models\Place,
     *     final_score: float,
     *     score: float,
     *     score_breakdown: array<string, float>
     *   }>
     * }
     */
    public function recommend(User $user, array $filters = [], ?string $algorithmVersion = null): array
    {
        $algorithmVersion ??= (string) config('recommendations.default_algorithm');
        $algorithm = $this->algorithm($algorithmVersion);
        $weights = $this->normalizeWeights($algorithm['weights'] ?? []);

        $analysis = $this->behaviorAnalyzer->analyze($user->id);
        $behaviorProfile = $analysis['behavior_profile'] ?? [];
        $isColdStart = $this->isColdStart($behaviorProfile);

        $places = $this->candidateQuery($filters)->with(['images'])->get();

        if ($places->isEmpty()) {
            return [
                'algorithm_version' => $algorithmVersion,
                'algorithm_name' => $algorithm['name'] ?? null,
                'items' => collect(),
            ];
        }

        $categoryCounts = $places
            ->pluck('category')
            ->map(fn ($category) => $category ?: 'unknown')
            ->countBy()
            ->all();

        $items = $places
            ->map(function (Place $place) use ($weights, $behaviorProfile, $isColdStart, $categoryCounts): array {
                $behaviorMatch = $isColdStart
                    ? $this->coldStartBehaviorMatch($place)
                    : $this->behaviorMatch($behaviorProfile, $place);

                $placeQuality = $this->placeQuality($place);
                $popularity = $this->popularity($place);
                $googleRating = $this->googleRating($place);
                $diversityBonus = $this->diversityBonus($place, $categoryCounts);

                $finalScore = (
                    ($weights['behavior_match'] * $behaviorMatch)
                    + ($weights['place_quality'] * $placeQuality)
                    + ($weights['popularity'] * $popularity)
                    + ($weights['google_rating'] * $googleRating)
                    + ($weights['diversity_bonus'] * $diversityBonus)
                );

                return [
                    'place' => $place,
                    'final_score' => round($finalScore, 4),
                    'score' => round($finalScore, 4),
                    'score_breakdown' => [
                        'behavior_match' => round($behaviorMatch, 4),
                        'place_quality' => round($placeQuality, 4),
                        'popularity' => round($popularity, 4),
                        'google_rating' => round($googleRating, 4),
                        'diversity_bonus' => round($diversityBonus, 4),
                    ],
                ];
            })
            ->sortByDesc('final_score')
            ->values();

        return [
            'algorithm_version' => $algorithmVersion,
            'algorithm_name' => $algorithm['name'] ?? null,
            'items' => $items,
        ];
    }

    /**
     * @return array<int, array{
     *   key: string,
     *   name: string,
     *   description: string,
     *   weights: array<string, float>
     * }>
     */
    public function availableAlgorithms(): array
    {
        $algorithms = (array) config('recommendations.algorithms', []);

        return collect($algorithms)->map(function (array $definition, string $key): array {
            return [
                'key' => $key,
                'name' => (string) ($definition['name'] ?? $key),
                'description' => (string) ($definition['description'] ?? ''),
                'weights' => $this->normalizeWeights($definition['weights'] ?? []),
            ];
        })->values()->all();
    }

    /**
     * @param array{
     *   limit?: int,
     *   city?: string,
     *   governorate?: string,
     *   category?: string,
     *   budget_tier?: string,
     *   group_type?: string,
     *   lat?: float,
     *   lng?: float,
     *   radius_km?: float,
     * } $filters
     */
    private function candidateQuery(array $filters)
    {
        $query = Place::query()
            ->where('status', 'Approved')
            ->where('safety_status', 'open');

        if (! empty($filters['city'])) {
            $query->where('city', $filters['city']);
        }

        if (! empty($filters['governorate'])) {
            $query->where('governorate', $filters['governorate']);
        }

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (! empty($filters['budget_tier'])) {
            $query->where('budget_tier', $filters['budget_tier']);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $behaviorProfile
     */
    private function isColdStart(array $behaviorProfile): bool
    {
        if (empty($behaviorProfile)) {
            return true;
        }

        foreach ($behaviorProfile as $value) {
            if (is_numeric($value) && (float) $value > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $behaviorProfile
     */
    private function behaviorMatch(array $behaviorProfile, Place $place): float
    {
        $placeScores = $place->scores ?? [];
        $sum = 0.0;
        $count = 0;

        foreach (self::SCORE_FIELDS as $profileKey => $placeKey) {
            if (! array_key_exists($profileKey, $behaviorProfile)) {
                continue;
            }

            $profileValue = $this->normalizeScore((float) $behaviorProfile[$profileKey]);
            $placeValue = $this->normalizeScore((float) ($placeScores[$placeKey] ?? 0));

            $sum += $profileValue * $placeValue;
            $count++;
        }

        return $count > 0 ? $sum / $count : 0.0;
    }

    private function coldStartBehaviorMatch(Place $place): float
    {
        return ($this->placeQuality($place) + $this->popularity($place) + $this->googleRating($place)) / 3;
    }

    private function placeQuality(Place $place): float
    {
        $scores = $place->scores ?? [];
        $values = [];

        foreach (array_values(self::SCORE_FIELDS) as $field) {
            $value = $scores[$field] ?? null;
            $values[] = is_numeric($value) ? $this->normalizeScore((float) $value) : 0.0;
        }

        return count($values) > 0 ? array_sum($values) / count($values) : 0.0;
    }

    private function popularity(Place $place): float
    {
        return $this->normalizeScore((float) ($place->popularity_score ?? 0));
    }

    private function googleRating(Place $place): float
    {
        $rating = $place->google_rating;

        return is_numeric($rating) ? min(1.0, max(0.0, (float) $rating / 5)) : 0.0;
    }

    /**
     * Gives rare categories a higher bonus than frequent ones.
     *
     * @param array<string, int> $categoryCounts
     */
    private function diversityBonus(Place $place, array $categoryCounts): float
    {
        $category = $place->category ?: 'unknown';
        $count = (int) ($categoryCounts[$category] ?? 1);
        $maxCount = max($categoryCounts ?: [1]);

        if ($maxCount <= 1) {
            return 0.0;
        }

        return 1.0 - (($count - 1) / ($maxCount - 1));
    }

    /**
     * @param array<string, mixed> $weights
     * @return array<string, float>
     */
    private function normalizeWeights(array $weights): array
    {
        $missing = array_values(array_diff(self::REQUIRED_WEIGHTS, array_keys($weights)));
        if ($missing !== []) {
            throw new InvalidArgumentException('Recommendation algorithm weights are missing: '.implode(', ', $missing));
        }

        $normalized = [];
        foreach (self::REQUIRED_WEIGHTS as $key) {
            $value = $weights[$key];
            if (! is_numeric($value)) {
                throw new InvalidArgumentException("Recommendation weight [{$key}] must be numeric.");
            }
            $normalized[$key] = (float) $value;
        }

        $sum = array_sum($normalized);
        if ($sum <= 0) {
            throw new InvalidArgumentException('Recommendation algorithm weights must sum to a positive number.');
        }

        foreach ($normalized as $key => $value) {
            $normalized[$key] = $value / $sum;
        }

        return $normalized;
    }

    /**
     * @return array{name: string, description: string, weights: array<string, mixed>}
     */
    private function algorithm(string $algorithmVersion): array
    {
        $algorithms = (array) config('recommendations.algorithms', []);
        if (! array_key_exists($algorithmVersion, $algorithms)) {
            throw new InvalidArgumentException("Unknown recommendation algorithm [{$algorithmVersion}].");
        }

        return $algorithms[$algorithmVersion];
    }

    private function normalizeScore(float $value): float
    {
        return min(1.0, max(0.0, $value > 1 ? $value / 100 : $value));
    }
}
