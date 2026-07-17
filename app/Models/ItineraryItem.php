<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItineraryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'itinerary_id',
        'place_id',
        'day_number',
        'visit_order',
        'planned_date',
        'start_time',
        'end_time',
        'estimated_visit_minutes',
        'estimated_arrival',
        'transit_minutes_from_prev',
        'notes',
        'is_locked',
        'metadata',
    ];

    protected $casts = [
        'planned_date'            => 'date',
        'is_locked'               => 'boolean',
        'metadata'                => 'array',
        'estimated_visit_minutes' => 'integer',
        'transit_minutes_from_prev' => 'integer',
    ];

    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
