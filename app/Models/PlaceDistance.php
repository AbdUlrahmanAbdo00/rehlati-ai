<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceDistance extends Model
{
    use HasFactory;

    public $timestamps = false;
    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['place_a_id', 'place_b_id', 'distance_km', 'travel_time_minutes'];

    public function placeA()
    {
        return $this->belongsTo(Place::class, 'place_a_id');
    }

    public function placeB()
    {
        return $this->belongsTo(Place::class, 'place_b_id');
    }
}
