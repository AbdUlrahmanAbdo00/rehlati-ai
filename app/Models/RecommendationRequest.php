<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecommendationRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'request_uuid',
        'user_id',
        'algorithm_version',
        'algorithm_name',
        'interaction_weights_version',
        'user_state',
        'profile_confidence',
        'weights_snapshot',
        'context',
        'status',
        'fallback_used',
        'fallback_reason',
        'candidate_count',
        'result_count',
        'duration_ms',
        'error_code',
        'error_message',
        'requested_at',
        'completed_at',
    ];

    protected $casts = [
        'profile_confidence' => 'float',
        'weights_snapshot' => 'array',
        'context' => 'array',
        'fallback_used' => 'boolean',
        'candidate_count' => 'integer',
        'result_count' => 'integer',
        'duration_ms' => 'integer',
        'requested_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(RecommendationResult::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(UserInteraction::class);
    }

    public function impressionBatches(): HasMany
    {
        return $this->hasMany(RecommendationImpressionBatch::class);
    }
}
