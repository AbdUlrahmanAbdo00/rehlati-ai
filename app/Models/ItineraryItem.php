<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItineraryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'itinerary_id',
        'place_id',
        'day_number',
        'visit_order',
        'estimated_arrival',
        'transit_minutes_from_prev',
        'notes',
    ];

    public function itinerary()
    {
        return $this->belongsTo(Itinerary::class);
    }

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
