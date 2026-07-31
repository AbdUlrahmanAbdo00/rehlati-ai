<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceMedia extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    protected $table = 'place_media';

    protected $fillable = [
        'place_id',
        'media_type',
        'provider',
        'source_url',
        'caption',
        'cloudinary_public_id',
        'cloudinary_secure_url',
        'thumbnail_url',
        'duration_seconds',
        'bytes',
        'status',
        'failure_reason',
        'is_primary',
        'sort_order',
        'provider_meta',
        'uploaded_at',
    ];

    protected $casts = [
        'duration_seconds' => 'float',
        'bytes' => 'integer',
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
        'provider_meta' => 'array',
        'uploaded_at' => 'datetime',
    ];

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
