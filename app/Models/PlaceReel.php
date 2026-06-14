<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceReel extends Model
{
    use HasFactory;

    protected $fillable = [
        'place_id',
        'reel_url',
        'instagram_username',
        'caption',
        'likes_count',
        'thumbnail_url',
        'is_featured',
        'platform',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
    ];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
