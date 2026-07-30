<?php

namespace App\Services\Recommendations;

use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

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

    private const COLD_START_COMPONENTS = [
        'behavior_match',
        'preference_match',
        'place_quality',
        'popularity',
        'google_rating',
    ];

    public function __construct(
        private readonly BehaviorAnalyzer $behaviorAnalyzer,
        private readonly PlaceSemanticSearch $semanticSearch,
    ) {}

    public function recommend(User $user, array $filters = [], ?string $algorithmVersion = null): array
    {
        $algorithmVersion ??= (string) config('recommendations.default_algorithm');
        $algorithm = $this->algorithm($algorithmVersion);
        $algorithmWeights = $this->normalizeWeights($algorithm['weights'] ?? []);
        $analysis = $this->behaviorAnalyzer->analyze($user->id);
        $state = (string) ($analysis['user_state'] ?? 'pure_cold_start');
        $inspiration = $this->normalizeInspirationContext($filters);
        $semanticContext = $this->semanticContext($inspiration, $filters, $algorithmVersion);
        $effectiveFilters = $this->effectiveFilters($filters, $inspiration);

        $candidateQuery = $this->candidateQuery($effectiveFilters);
        if ($semanticContext['candidate_ids'] !== []) {
            $candidateQuery->whereIn('id', $semanticContext['candidate_ids']);
        }

        $places = $candidateQuery->with(['images'])->get();
        if ($places->isEmpty() && $semanticContext['candidate_ids'] !== []) {
            $places = $this->candidateQuery($effectiveFilters)->with(['images'])->get();
        }

        if ($places->isEmpty()) {
            return $this->emptyResult($algorithmVersion, $algorithm, $analysis, $semanticContext);
        }

        $rawItems = $places
            ->map(fn (Place $place): array => $this->scorePlace(
                $place,
                $analysis,
                $state,
                $algorithmWeights,
                $semanticContext['scores'][$place->id] ?? null,
                $semanticContext['query']
            ))
            ->sortByDesc('raw_score')
            ->values()
            ->map(function (array $item, int $index): array {
                $item['raw_rank'] = $index + 1;

                return $item;
            });

        $items = $this->rerankForDiversity($rawItems, $algorithmWeights['diversity_bonus']);

        return [
            'algorithm_version' => $algorithmVersion,
            'algorithm_name' => $algorithm['name'] ?? null,
            'interaction_weights_version' => $analysis['interaction_weights_version'],
            'user_state' => $state,
            'profile_confidence' => $analysis['confidence'],
            'inspiration_used' => $semanticContext['used'],
            'semantic_query' => $semanticContext['query'],
            'semantic_candidate_count' => count($semanticContext['candidate_ids']),
            'items' => $items,
        ];
    }

    public function availableAlgorithms(): array
    {
        return collect((array) config('recommendations.algorithms', []))
            ->map(function (array $definition, string $key): array {
                return [
                    'key' => $key,
                    'name' => (string) ($definition['name'] ?? $key),
                    'description' => (string) ($definition['description'] ?? ''),
                    'weights' => $this->normalizeWeights($definition['weights'] ?? []),
                ];
            })->values()->all();
    }

    private function scorePlace(
        Place $place,
        array $analysis,
        string $state,
        array $algorithmWeights,
        ?float $semanticMatch = null,
        ?string $semanticQuery = null,
    ): array
    {
        $behaviorMatch = $this->behaviorMatch($analysis['behavior_profile'] ?? [], $place);
        $preferenceMatch = $this->preferenceMatch($analysis['preference_profile'] ?? [], $place);
        $confidence = (float) ($analysis['confidence'] ?? 0.0);
        $personalizationMatch = empty($analysis['preference_profile'])
            ? $behaviorMatch
            : (($confidence * $behaviorMatch) + ((1 - $confidence) * $preferenceMatch));
        $placeQuality = $this->placeQuality($place);
        $popularity = $this->popularity($place);
        $googleRating = $this->googleRating($place);
        $semanticMatch = $semanticMatch !== null ? min(1.0, max(0.0, $semanticMatch)) : 0.0;
        $semanticWeight = $semanticMatch > 0.0 ? (float) config('recommendations.inspiration.semantic_weight', 0.25) : 0.0;
        $semanticBoost = $semanticMatch * $semanticWeight;

        $components = [
            'behavior_match' => $state === 'behavioral_user' ? $personalizationMatch : $behaviorMatch,
            'preference_match' => $preferenceMatch,
            'place_quality' => $placeQuality,
            'popularity' => $popularity,
            'google_rating' => $googleRating,
        ];

        $weights = $state === 'behavioral_user'
            ? [
                'behavior_match' => $algorithmWeights['behavior_match'],
                'preference_match' => 0.0,
                'place_quality' => $algorithmWeights['place_quality'],
                'popularity' => $algorithmWeights['popularity'],
                'google_rating' => $algorithmWeights['google_rating'],
            ]
            : $this->coldStartWeights($state);

        $weighted = [];
        foreach ($components as $key => $value) {
            $weighted[$key] = ($weights[$key] ?? 0.0) * $value;
        }
        $rawScore = array_sum($weighted) + $semanticBoost;

        return [
            'place' => $place,
            'raw_score' => round($rawScore, 4),
            'final_score' => round($rawScore, 4),
            'score' => round($rawScore, 4),
            'raw_rank' => 0,
            'final_rank' => 0,
            'reason_codes' => [],
            'score_breakdown' => [
                'behavior_match' => round($behaviorMatch, 4),
                'preference_match' => round($preferenceMatch, 4),
                'personalization_match' => round($personalizationMatch, 4),
                'place_quality' => round($placeQuality, 4),
                'popularity' => round($popularity, 4),
                'google_rating' => round($googleRating, 4),
                'semantic_match' => round($semanticMatch, 4),
                'semantic_weight' => round($semanticWeight, 4),
                'semantic_boost' => round($semanticBoost, 4),
                'semantic_query' => $semanticQuery,
                'diversity_bonus' => 0.0,
                'formula_weights' => collect($weights)->map(fn ($weight) => round((float) $weight, 4))->all(),
                'weighted_components' => collect($weighted)->map(fn ($value) => round((float) $value, 4))->all(),
            ],
            '_user_state' => $state,
        ];
    }

    private function rerankForDiversity(Collection $rawItems, float $diversityWeight): Collection
    {
        $remaining = $rawItems->values();
        $selected = collect();
        $categoryCounts = [];
        $diversityWeight = max(0.0, $diversityWeight);
        $floor = min(1.0, max(0.0, (float) config('recommendations.reranking.seen_category_bonus_floor', 0.20)));

        while ($remaining->isNotEmpty()) {
            $evaluated = $remaining->map(function (array $item) use ($categoryCounts, $diversityWeight, $floor): array {
                $category = $item['place']->category ?: 'unknown';
                $seenCount = (int) ($categoryCounts[$category] ?? 0);
                $diversityBonus = $seenCount === 0 ? 1.0 : max($floor, 1 / ($seenCount + 1));
                $item['_diversity_bonus'] = $diversityBonus;
                $item['_rerank_score'] = min(1.0, $item['raw_score'] + ($diversityWeight * $diversityBonus));

                return $item;
            })->sort(function (array $left, array $right): int {
                return [$right['_rerank_score'], -$right['raw_rank']]
                    <=> [$left['_rerank_score'], -$left['raw_rank']];
            })->values();

            $winner = $evaluated->first();
            $category = $winner['place']->category ?: 'unknown';
            $categoryCounts[$category] = (int) ($categoryCounts[$category] ?? 0) + 1;
            $winner['final_rank'] = $selected->count() + 1;
        $winner['final_score'] = round($winner['_rerank_score'], 4);
        $winner['score'] = $winner['final_score'];
        $winner['score_breakdown']['diversity_bonus'] = round($winner['_diversity_bonus'], 4);
        $winner['reason_codes'] = $this->reasonCodes($winner);
        unset($winner['_rerank_score'], $winner['_diversity_bonus'], $winner['_user_state']);
            $selected->push($winner);

            $remaining = $remaining
                ->reject(fn (array $item): bool => $item['place']->id === $winner['place']->id)
                ->values();
        }

        return $selected;
    }

    private function reasonCodes(array $item): array
    {
        $breakdown = $item['score_breakdown'];
        $reasons = [];

        if ($item['_user_state'] === 'pure_cold_start') {
            $reasons[] = 'cold_start_quality_fallback';
        }
        if ($breakdown['preference_match'] >= 0.6) {
            $reasons[] = 'matches_stated_preferences';
        }
        if ($item['_user_state'] === 'behavioral_user' && $breakdown['behavior_match'] >= 0.5) {
            $reasons[] = 'matches_behavior_history';
        }
        if ($breakdown['place_quality'] >= 0.7) {
            $reasons[] = 'high_place_quality';
        }
        if ($breakdown['popularity'] >= 0.7) {
            $reasons[] = 'popular_place';
        }
        if ($breakdown['google_rating'] >= 0.8) {
            $reasons[] = 'high_combined_rating';
        }
        if (($breakdown['semantic_match'] ?? 0.0) >= 0.65) {
            $reasons[] = 'matches_inspiration_context';
        }
        if ($breakdown['diversity_bonus'] >= 1.0 && $item['final_rank'] < $item['raw_rank']) {
            $reasons[] = 'category_diversity';
        }

        return $reasons !== [] ? $reasons : ['balanced_recommendation'];
    }

    private function coldStartWeights(string $state): array
    {
        $configured = (array) config("recommendations.cold_start_weights.{$state}", []);
        $missing = array_diff(self::COLD_START_COMPONENTS, array_keys($configured));
        if ($missing !== []) {
            throw new InvalidArgumentException('Cold-start weights are missing: '.implode(', ', $missing));
        }

        $weights = collect($configured)->map(fn ($weight): float => (float) $weight)->all();
        $sum = array_sum($weights);
        if ($sum <= 0) {
            throw new InvalidArgumentException("Cold-start weights for [{$state}] must sum to a positive number.");
        }

        return collect($weights)->map(fn ($weight): float => $weight / $sum)->all();
    }

    private function behaviorMatch(array $behaviorProfile, Place $place): float
    {
        $placeScores = $place->scores ?? [];
        $sum = 0.0;
        $count = 0;

        foreach (self::SCORE_FIELDS as $profileKey => $placeKey) {
            if (! array_key_exists($profileKey, $behaviorProfile)) {
                continue;
            }

            $rawProfileValue = (float) $behaviorProfile[$profileKey];
            $profileValue = abs($rawProfileValue) > 1 ? $rawProfileValue / 100 : $rawProfileValue;
            $profileValue = max(-1.0, min(1.0, $profileValue));
            $placeValue = $this->normalizeScore((float) ($placeScores[$placeKey] ?? 0));
            $sum += $profileValue * $placeValue;
            $count++;
        }

        return $count > 0 ? min(1.0, max(0.0, $sum / $count)) : 0.0;
    }

    private function preferenceMatch(array $preferenceProfile, Place $place): float
    {
        return min(1.0, max(0.0, (float) ($preferenceProfile[$place->category] ?? 0.0)));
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
        $rating = $place->combined_rating ?? $place->google_rating;

        return is_numeric($rating) ? min(1.0, max(0.0, (float) $rating / 5)) : 0.0;
    }

    private function candidateQuery(array $filters)
    {
        $query = Place::query()->where('status', 'Approved')->where('safety_status', 'open');

        foreach (['city', 'governorate', 'category', 'budget_tier'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query;
    }

    private function effectiveFilters(array $filters, array $inspiration): array
    {
        $effective = $filters;

        foreach (['city', 'governorate', 'category', 'budget_tier'] as $field) {
            if (empty($effective[$field]) && ! empty($inspiration[$field])) {
                $effective[$field] = $inspiration[$field];
            }
        }

        return $effective;
    }

    private function normalizeInspirationContext(array $filters): array
    {
        $inspiration = (array) ($filters['inspiration'] ?? []);
        $queryText = trim((string) ($filters['inspiration_text'] ?? $inspiration['query_text'] ?? ''));

        $specialInterests = $inspiration['special_interests'] ?? [];
        if (is_string($specialInterests)) {
            $specialInterests = [$specialInterests];
        }
        if (! is_array($specialInterests)) {
            $specialInterests = [];
        }

        return [
            'query_text' => $queryText,
            'travel_motivation' => trim((string) ($inspiration['travel_motivation'] ?? $inspiration['motivation'] ?? '')),
            'environment_preference' => trim((string) ($inspiration['environment_preference'] ?? $inspiration['environment'] ?? '')),
            'weather_preference' => trim((string) ($inspiration['weather_preference'] ?? $inspiration['weather'] ?? '')),
            'exploration_level' => trim((string) ($inspiration['exploration_level'] ?? $inspiration['exploration'] ?? '')),
            'special_interests' => collect($specialInterests)
                ->map(fn ($item): string => trim((string) $item))
                ->filter()
                ->values()
                ->all(),
            'budget_tier' => trim((string) ($inspiration['budget_tier'] ?? $filters['budget_tier'] ?? '')),
            'notes' => trim((string) ($inspiration['notes'] ?? '')),
            'city' => trim((string) ($inspiration['city'] ?? $filters['city'] ?? '')),
            'governorate' => trim((string) ($inspiration['governorate'] ?? $filters['governorate'] ?? '')),
            'category' => trim((string) ($inspiration['category'] ?? $filters['category'] ?? '')),
        ];
    }

    private function semanticContext(array $inspiration, array $filters, string $algorithmVersion): array
    {
        $query = $this->buildSemanticQuery($inspiration);
        if ($query === '') {
            return [
                'used' => false,
                'query' => null,
                'candidate_ids' => [],
                'scores' => [],
            ];
        }

        $semanticFilters = array_filter([
            'city' => $inspiration['city'] ?: ($filters['city'] ?? null),
            'governorate' => $inspiration['governorate'] ?: ($filters['governorate'] ?? null),
            'category' => $inspiration['category'] ?: ($filters['category'] ?? null),
            'budget_tier' => $inspiration['budget_tier'] ?: ($filters['budget_tier'] ?? null),
        ], fn ($value): bool => $value !== null && $value !== '');

        try {
            $limit = max(1, (int) config('recommendations.inspiration.semantic_candidate_limit', 50));
            $results = $this->semanticSearch->search($query, $limit, $semanticFilters);
        } catch (Throwable) {
            return [
                'used' => false,
                'query' => $query,
                'candidate_ids' => [],
                'scores' => [],
            ];
        }

        $scores = collect($results)
            ->mapWithKeys(function (object $row): array {
                $placeId = (int) ($row->place_id ?? 0);

                return $placeId > 0 ? [$placeId => round((float) ($row->semantic_similarity ?? 0.0), 4)] : [];
            })
            ->all();

        return [
            'used' => $scores !== [],
            'query' => $query,
            'candidate_ids' => array_keys($scores),
            'scores' => $scores,
        ];
    }

    private function buildSemanticQuery(array $inspiration): string
    {
        $fragments = [];
        foreach ([
            'travel_motivation' => 'دافع السفر',
            'environment_preference' => 'تفضيل البيئة',
            'weather_preference' => 'الطقس المفضل',
            'exploration_level' => 'مستوى الاستكشاف',
            'budget_tier' => 'الميزانية',
            'notes' => 'ملاحظات',
            'city' => 'المدينة',
            'governorate' => 'المحافظة',
            'category' => 'التصنيف',
        ] as $key => $label) {
            $value = trim((string) ($inspiration[$key] ?? ''));
            if ($value !== '') {
                $fragments[] = "{$label}: {$value}";
            }
        }

        if ($inspiration['special_interests'] !== []) {
            $fragments[] = 'الاهتمامات الخاصة: '.implode(', ', $inspiration['special_interests']);
        }
        if (trim((string) ($inspiration['query_text'] ?? '')) !== '') {
            $fragments[] = 'نص المحادثة: '.trim((string) $inspiration['query_text']);
        }

        return implode('. ', $fragments);
    }

    private function normalizeWeights(array $weights): array
    {
        $missing = array_values(array_diff(self::REQUIRED_WEIGHTS, array_keys($weights)));
        if ($missing !== []) {
            throw new InvalidArgumentException('Recommendation algorithm weights are missing: '.implode(', ', $missing));
        }

        $normalized = [];
        foreach (self::REQUIRED_WEIGHTS as $key) {
            if (! is_numeric($weights[$key])) {
                throw new InvalidArgumentException("Recommendation weight [{$key}] must be numeric.");
            }
            $normalized[$key] = (float) $weights[$key];
        }

        $sum = array_sum($normalized);
        if ($sum <= 0) {
            throw new InvalidArgumentException('Recommendation algorithm weights must sum to a positive number.');
        }

        return collect($normalized)->map(fn ($weight): float => $weight / $sum)->all();
    }

    private function algorithm(string $algorithmVersion): array
    {
        $algorithms = (array) config('recommendations.algorithms', []);
        if (! array_key_exists($algorithmVersion, $algorithms)) {
            throw new InvalidArgumentException("Unknown recommendation algorithm [{$algorithmVersion}].");
        }

        return $algorithms[$algorithmVersion];
    }

    private function emptyResult(string $algorithmVersion, array $algorithm, array $analysis, array $semanticContext = []): array
    {
        return [
            'algorithm_version' => $algorithmVersion,
            'algorithm_name' => $algorithm['name'] ?? null,
            'interaction_weights_version' => $analysis['interaction_weights_version'],
            'user_state' => $analysis['user_state'],
            'profile_confidence' => $analysis['confidence'],
            'inspiration_used' => (bool) ($semanticContext['used'] ?? false),
            'semantic_query' => $semanticContext['query'] ?? null,
            'semantic_candidate_count' => count($semanticContext['candidate_ids'] ?? []),
            'items' => collect(),
        ];
    }

    private function normalizeScore(float $value): float
    {
        return min(1.0, max(0.0, $value > 1 ? $value / 100 : $value));
    }
}
