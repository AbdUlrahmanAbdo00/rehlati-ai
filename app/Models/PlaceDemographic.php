<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceDemographic extends Model
{
    use HasFactory;

    protected $fillable = [
        'place_id',
        'family_friendly',
        'couples_romantic',
        'friends_social',
        'adventure_solo',
        'wheelchair_accessible',
        'child_friendly',
        'elderly_friendly',
    ];

    protected $casts = [
        'family_friendly'      => 'boolean',
        'couples_romantic'     => 'boolean',
        'friends_social'       => 'boolean',
        'adventure_solo'       => 'boolean',
        'wheelchair_accessible'=> 'boolean',
        'child_friendly'       => 'boolean',
        'elderly_friendly'     => 'boolean',
    ];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
