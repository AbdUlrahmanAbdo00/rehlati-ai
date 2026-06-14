<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'w_historical',
        'w_religious',
        'w_nature',
        'w_cultural',
        'w_culinary',
        'w_entertainment',
        'w_lifestyle',
        'max_budget_tier',
        'trip_days',
        'max_hours_per_day',
        'group_type',
        'has_children',
        'mobility_limited',
        'nationality',
        'age',
    ];

    protected $casts = [
        'has_children'    => 'boolean',
        'mobility_limited'=> 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
