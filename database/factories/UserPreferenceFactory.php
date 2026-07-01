<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserPreference>
 */
class UserPreferenceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'          => User::factory(),
            'group_type'       => fake()->randomElement(['solo', 'couple', 'friends', 'family']),
            'max_budget_tier'  => fake()->randomElement(['free', 'low', 'medium', 'high']),
            'w_historical'     => fake()->randomFloat(2, 0.0, 1.0),
            'w_religious'      => fake()->randomFloat(2, 0.0, 1.0),
            'w_nature'         => fake()->randomFloat(2, 0.0, 1.0),
            'w_cultural'       => fake()->randomFloat(2, 0.0, 1.0),
            'w_culinary'       => fake()->randomFloat(2, 0.0, 1.0),
            'w_entertainment'  => fake()->randomFloat(2, 0.0, 1.0),
            'w_lifestyle'      => fake()->randomFloat(2, 0.0, 1.0),
            'trip_days'        => fake()->numberBetween(1, 14),
            'max_hours_per_day'=> fake()->numberBetween(4, 12),
            'has_children'     => false,
            'mobility_limited' => false,
        ];
    }
}
