<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'place_id', 'image_url', 'is_main_image',
        'photo_order', 'photo_source',
        'photo_name', 'width', 'height',
        'wikimedia_url', 'wikimedia_attribution',
    ];

    protected $casts = [
        'is_main_image' => 'boolean',
    ];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
