<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlaceAiTip extends Model
{
    use HasFactory;

    protected $fillable = [
        'place_id',
        'practical_tips',
        'warnings',
        'what_to_bring',
        'best_for',
        'not_recommended_for',
        'ai_summary_tip',
    ];

    protected $casts = [
        'practical_tips'      => 'array',
        'warnings'            => 'array',
        'what_to_bring'       => 'array',
        'best_for'            => 'array',
        'not_recommended_for' => 'array',
    ];

    public function place()
    {
        return $this->belongsTo(Place::class);
    }
}
