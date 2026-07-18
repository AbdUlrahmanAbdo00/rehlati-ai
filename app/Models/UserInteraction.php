<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserInteraction extends Model
{
    use HasFactory;

    public $timestamps = true;

    protected $fillable = [
        'user_id',
        'place_id',
        'recommendation_request_id',
        'recommendation_result_id',
        'impression_batch_id',
        'interaction_type',
        'source',
        'weight',
        'weight_version',
        'metadata',
        'event_uuid',
        'duration_ms',
        'occurred_at',
        'action',
        'duration_seconds',
        'session_id',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'weight' => 'float',
        'metadata' => 'array',
        'duration_ms' => 'integer',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function place()
    {
        return $this->belongsTo(Place::class);
    }

    public function recommendationRequest()
    {
        return $this->belongsTo(RecommendationRequest::class);
    }

    public function recommendationResult()
    {
        return $this->belongsTo(RecommendationResult::class);
    }

    public function impressionBatch()
    {
        return $this->belongsTo(RecommendationImpressionBatch::class, 'impression_batch_id');
    }
}
