<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceEmbedding extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SUPERSEDED = 'superseded';

    protected $fillable = [
        'place_id', 'model_name', 'model_version', 'document_version',
        'embedding_dimension', 'embedding', 'content_hash', 'source_locale',
        'status', 'failure_reason', 'attempt_count', 'request_uuid', 'active_key',
    ];

    protected $casts = [
        'embedding_dimension' => 'integer',
        'embedding' => 'array',
        'attempt_count' => 'integer',
    ];

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
