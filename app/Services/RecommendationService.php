<?php

namespace App\Services;

use App\Models\Place;
use App\Models\UserPreference;
use Illuminate\Support\Collection;

class RecommendationService
{
    // Category → preference weight column mapping
    private const CATEGORY_WEIGHT_MAP = [
        'Historical'   => 'w_historical',
        'Religious'    => 'w_religious',
        'Nature'       => 'w_nature',
        'Cultural_Hub' => 'w_cultural',
        'Culinary'     => 'w_culinary',
        'Entertainment'=> 'w_entertainment',
        'Lifestyle'    => 'w_lifestyle',
        'Accommodation'=> 'w_lifestyle',
    ];

    // Budget tier ordering for hard constraint
    private const BUDGET_ORDER = ['free' => 0, 'low' => 1, 'medium' => 2, 'high' => 3];

    /**
     * Main recommendation entry point.
     *
     * @param  array{
     *   group_type?: string,
     *   budget_tier?: string,
     *   governorate?: string,
     *   lat?: float,
     *   lng?: float,
     *   radius_km?: float,
     *   limit?: int,
     * } $params
     */
    public function recommend(UserPreference $prefs, array $params = []): Collection
    {
        $groupType  = $params['group_type']  ?? $prefs->group_type;
        $maxBudget  = $params['budget_tier'] ?? $prefs->max_budget_tier;
        $limit      = (int) ($params['limit'] ?? 20);
        $userLat    = isset($params['lat'])  ? (float) $params['lat']  : null;
        $userLng    = isset($params['lng'])  ? (float) $params['lng']  : null;
        $radiusKm   = isset($params['radius_km']) ? (float) $params['radius_km'] : null;

        // ── Fetch candidates ───────────────────────────────────────────────
        $query = Place::query()
            ->where('status', 'Approved')
            ->where('safety_status', 'open')
            ->whereNotNull('scores')
            ->with(['images']);

        // Hard filter: governorate
        if (! empty($params['governorate'])) {
            $query->where('governorate', $params['governorate']);
        }

        // Hard filter: budget (≤ user max)
        if ($maxBudget && isset(self::BUDGET_ORDER[$maxBudget])) {
            $maxOrder = self::BUDGET_ORDER[$maxBudget];
            $allowed  = array_keys(array_filter(
                self::BUDGET_ORDER,
                fn ($v) => $v <= $maxOrder
            ));
            $query->where(function ($q) use ($allowed): void {
                $q->whereIn('budget_tier', $allowed)->orWhereNull('budget_tier');
            });
        }

        // Hard filter: mobility
        if ($prefs->mobility_limited) {
            $query->whereHas('demographics', fn ($q) => $q->where('wheelchair_accessible', true));
        }

        // Hard filter: has_children
        if ($prefs->has_children) {
            $query->whereHas('demographics', fn ($q) => $q->where('child_friendly', true));
        }

        // Geo radius pre-filter (Haversine approximate via bounding box for speed)
        if ($userLat !== null && $userLng !== null && $radiusKm !== null) {
            $latDelta = $radiusKm / 111.0;
            $lngDelta = $radiusKm / (111.0 * cos(deg2rad($userLat)));
            $query->whereBetween('latitude',  [$userLat - $latDelta,  $userLat + $latDelta])
                  ->whereBetween('longitude', [$userLng - $lngDelta, $userLng + $lngDelta]);
        }

        $candidates = $query->get();

        // ── Score each candidate ───────────────────────────────────────────
        $scored = $candidates->map(function (Place $place) use ($prefs, $groupType, $userLat, $userLng): array {
            $score = $this->computeScore($place, $prefs, $groupType, $userLat, $userLng);
            return ['place' => $place, 'score' => $score];
        });

        return $scored
            ->sortByDesc('score')
            ->take($limit)
            ->values()
            ->map(fn ($item) => ['place' => $item['place'], 'score' => round($item['score'], 4)]);
    }

    // ── Scoring ────────────────────────────────────────────────────────────

    private function computeScore(
        Place $place,
        UserPreference $prefs,
        string $groupType,
        ?float $userLat,
        ?float $userLng
    ): float {
        $scores = $place->scores ?? [];
        if (empty($scores)) {
            return 0.0;
        }

        // 1. Category preference dot-product (weight: 50%)
        $prefScore = $this->categoryPreferenceScore($place, $prefs, $scores);

        // 2. Group suitability (weight: 30%)
        $groupScore = $this->groupSuitabilityScore($place, $groupType);

        // 3. Distance factor (weight: 20%, only if user location provided)
        $distScore = $this->distanceScore($place, $userLat, $userLng);

        return ($prefScore * 0.50) + ($groupScore * 0.30) + ($distScore * 0.20);
    }

    private function categoryPreferenceScore(Place $place, UserPreference $prefs, array $scores): float
    {
        $weightCol  = self::CATEGORY_WEIGHT_MAP[$place->category] ?? null;
        $prefWeight = $weightCol ? (float) $prefs->{$weightCol} : 0.5;

        // Culture/history composite score
        $relevanceScore = match ($place->category) {
            'Historical'    => ($scores['history_score'] ?? 50) / 100,
            'Religious'     => ($scores['culture_score'] ?? 50) / 100,
            'Nature'        => ($scores['nature_score']  ?? 50) / 100,
            'Cultural_Hub'  => (($scores['culture_score'] ?? 50) + ($scores['history_score'] ?? 50)) / 200,
            'Culinary'      => ($scores['food_score']    ?? 50) / 100,
            'Entertainment' => ($scores['adventure_score'] ?? 50) / 100,
            'Lifestyle'     => ($scores['shopping_score'] ?? 50) / 100,
            'Accommodation' => ($scores['family_score']  ?? 50) / 100,
            default         => 0.5,
        };

        // popularity bonus (up to 0.1)
        $popularityBonus = (($place->popularity_score ?? 50) - 50) / 500;

        return ($prefWeight * $relevanceScore) + $popularityBonus;
    }

    private function groupSuitabilityScore(Place $place, string $groupType): float
    {
        $suitability = $place->group_suitability ?? [];
        if (empty($suitability)) {
            return 0.5;
        }

        $value = $suitability[$groupType] ?? $suitability['solo'] ?? 50;
        return (float) $value / 100;
    }

    private function distanceScore(Place $place, ?float $userLat, ?float $userLng): float
    {
        if ($userLat === null || $userLng === null || ! $place->latitude || ! $place->longitude) {
            return 0.5; // neutral if no user location
        }

        $km = $this->haversine($userLat, $userLng, (float) $place->latitude, (float) $place->longitude);

        // Score: 1.0 if 0 km, decays to 0 at 100 km
        return max(0.0, 1.0 - ($km / 100.0));
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthR = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthR * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
