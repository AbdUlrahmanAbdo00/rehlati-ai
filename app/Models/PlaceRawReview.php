<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlaceRawReview extends Model
{
    protected $fillable = ['place_id', 'review_text'];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
