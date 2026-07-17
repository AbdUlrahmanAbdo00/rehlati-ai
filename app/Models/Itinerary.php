<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Itinerary extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'governorate',
        'city',
        'trip_type',
        'budget_tier',
        'language',
        'status',
        'source',
        'share_token',
        'is_public',
        'shared_at',
        'pdf_path',
        'summary',
        'metadata',
        'start_date',
        'end_date',
        'fitness_score',
        'ga_generation',
        'was_selected',
    ];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'was_selected' => 'boolean',
        'is_public'    => 'boolean',
        'shared_at'    => 'datetime',
        'metadata'     => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItineraryItem::class)->orderBy('day_number')->orderBy('visit_order');
    }
}
