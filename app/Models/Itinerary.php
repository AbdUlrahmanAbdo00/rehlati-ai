<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Itinerary extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'governorate',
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
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(ItineraryItem::class)->orderBy('day_number')->orderBy('visit_order');
    }
}
