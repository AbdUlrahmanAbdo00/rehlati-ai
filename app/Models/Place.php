<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Place extends Model
{
    use HasFactory;

    public const SCORE_KEYS = [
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

    protected $fillable = [
        'name_ar', 'name_en', 'short_description_ar',
        'description_ar', 'description_en',
        'governorate', 'city', 'area_type',
        'latitude', 'longitude', 'distance_to_center_km',
        'category', 'sub_category', 'sub_category_ar',
        'cultural_vibe', 'budget_tier',
        'average_budget_syp_min', 'average_budget_syp_max',
        'duration_min_minutes', 'duration_max_minutes',
        'best_seasons', 'best_time_of_day', 'physical_difficulty',
        'ai_recommendation_triggers', 'global_counterpart',
        'has_live_events', 'outdoor_seating', 'has_restroom',
        'popularity_score', 'safety_status', 'status', 'added_by',
        'scores', 'group_suitability', 'ai_recommendation_reason',
        'google_place_id', 'google_rating', 'google_reviews_count',
        'combined_rating', 'combined_reviews_count',
        'phone', 'website', 'google_types',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'best_seasons' => 'array',
        'has_live_events' => 'boolean',
        'outdoor_seating' => 'boolean',
        'has_restroom' => 'boolean',
        'scores' => 'array',
        'group_suitability' => 'array',
        'google_types' => 'array',
        'google_rating' => 'float',
        'combined_rating' => 'float',
        'combined_reviews_count' => 'integer',
    ];

    public function images()
    {
        return $this->hasMany(PlaceImage::class)->orderBy('photo_order')->orderByDesc('is_main_image');
    }

    public function tags()
    {
        return $this->hasMany(PlaceTag::class);
    }

    public function demographics()
    {
        return $this->hasOne(PlaceDemographic::class);
    }

    public function openingHours()
    {
        return $this->hasMany(OpeningHour::class);
    }

    public function distancesFrom()
    {
        return $this->hasMany(PlaceDistance::class, 'place_a_id');
    }

    public function ratings()
    {
        return $this->hasMany(PlaceRating::class);
    }

    public function recommendationResults()
    {
        return $this->hasMany(RecommendationResult::class);
    }

    public function embeddings()
    {
        return $this->hasMany(PlaceEmbedding::class);
    }

    public function activeEmbedding()
    {
        return $this->hasOne(PlaceEmbedding::class)->where('status', PlaceEmbedding::STATUS_ACTIVE);
    }

    public function reels()
    {
        return $this->hasMany(PlaceReel::class)->orderByDesc('likes_count');
    }

    public function media()
    {
        return $this->hasMany(PlaceMedia::class)
            ->where('media_type', 'video')
            ->where('status', PlaceMedia::STATUS_READY)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderByDesc('id');
    }

    public function aiTips()
    {
        return $this->hasOne(PlaceAiTip::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function rawReviews()
    {
        return $this->hasMany(PlaceRawReview::class);
    }

    public function averageRating(): float
    {
        return round($this->ratings()->avg('rating') ?? 0, 1);
    }

    public function recalculateCombinedRating(): void
    {
        $localCount = $this->ratings()->count();
        $localSum = (float) $this->ratings()->sum('rating');
        $googleRating = $this->google_rating !== null ? (float) $this->google_rating : null;
        $googleCount = $googleRating !== null
            ? max(0, (int) ($this->google_reviews_count ?? 0))
            : 0;
        $combinedCount = $googleCount + $localCount;

        if ($combinedCount > 0) {
            $weightedGoogleSum = $googleRating !== null ? $googleRating * $googleCount : 0.0;
            $combinedRating = ($weightedGoogleSum + $localSum) / $combinedCount;
        } else {
            $combinedRating = $googleRating;
        }

        $this->forceFill([
            'combined_rating' => $combinedRating !== null ? round($combinedRating, 2) : null,
            'combined_reviews_count' => $combinedCount,
        ])->save();
    }
}
