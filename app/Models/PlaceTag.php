<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceTag extends Model
{
    use HasFactory;

    protected $fillable = ['place_id', 'tag', 'tag_type'];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }


}
