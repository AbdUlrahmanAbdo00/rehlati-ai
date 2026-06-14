<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OpeningHour extends Model
{
    use HasFactory;

    protected $fillable = [
        'place_id',
        'day_of_week',
        'opens_at',
        'closes_at',
        'is_closed',
        'special_note',
    ];

    protected $casts = [
        'is_closed' => 'boolean',
    ];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
