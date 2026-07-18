<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecommendationResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'result_uuid',
        'recommendation_request_id',
        'place_id',
        'raw_rank',
        'final_rank',
        'raw_score',
        'final_score',
        'score_breakdown',
        'reason_codes',
    ];

    protected $casts = [
        'raw_rank' => 'integer',
        'final_rank' => 'integer',
        'raw_score' => 'float',
        'final_score' => 'float',
        'score_breakdown' => 'array',
        'reason_codes' => 'array',
    ];

    public function recommendationRequest(): BelongsTo
    {
        return $this->belongsTo(RecommendationRequest::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(UserInteraction::class);
    }
}
