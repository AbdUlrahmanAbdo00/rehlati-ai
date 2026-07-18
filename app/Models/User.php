<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone_number',
        'age',
        'gender',
        'avatar_url',
        'role',
        'is_verified',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'age' => 'integer',
        'is_verified' => 'boolean',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return [
            'role' => $this->role,
            'is_verified' => (bool) $this->is_verified,
        ];
    }

    public function preferences()
    {
        return $this->hasOne(UserPreference::class);
    }

    public function itineraries()
    {
        return $this->hasMany(Itinerary::class);
    }

    /** Alias for itineraries — personal travel plans API. */
    public function plans()
    {
        return $this->itineraries();
    }

    public function interactions()
    {
        return $this->hasMany(UserInteraction::class);
    }

    public function recommendationRequests()
    {
        return $this->hasMany(RecommendationRequest::class);
    }

    public function recommendationImpressionBatches()
    {
        return $this->hasMany(RecommendationImpressionBatch::class);
    }

    public function ratings()
    {
        return $this->hasMany(PlaceRating::class);
    }

    public function chatSessions()
    {
        return $this->hasMany(ChatSession::class);
    }
}
