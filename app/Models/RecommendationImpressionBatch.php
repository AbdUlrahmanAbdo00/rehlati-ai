<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecommendationImpressionBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_uuid',
        'recommendation_request_id',
        'user_id',
        'source',
        'impressions_count',
        'visible_at',
        'metadata',
    ];

    protected $casts = [
        'impressions_count' => 'integer',
        'visible_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function recommendationRequest(): BelongsTo
    {
        return $this->belongsTo(RecommendationRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(UserInteraction::class, 'impression_batch_id');
    }
}
