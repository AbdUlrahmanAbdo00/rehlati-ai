<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Place>
 */
class PlaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'added_by' => User::factory(),
            'name_ar'              => fake()->words(3, true),
            'name_en'              => fake()->words(3, true),
            'short_description_ar' => fake()->sentence(),
            'description_ar'       => fake()->paragraph(),
            'governorate'          => fake()->randomElement(['Damascus', 'Aleppo', 'Homs', 'Idlib', 'Hama']),
            'city'                 => fake()->city(),
            'area_type'            => fake()->randomElement(['city_center', 'suburban', 'rural', 'coastal', 'mountain']),
            'latitude'             => fake()->latitude(32.0, 37.0),
            'longitude'            => fake()->longitude(35.5, 42.5),
            'category'             => fake()->randomElement([
                'Historical', 'Religious', 'Nature', 'Cultural_Hub',
                'Culinary', 'Entertainment', 'Lifestyle', 'Accommodation',
            ]),
            'cultural_vibe'        => fake()->randomElement([
                'Traditional_Tarab', 'Modern_Fusion', 'Youth_Hub',
                'Bohemian_Art', 'Historical_Educational', 'Quiet_Contemplative',
                'Vibrant_Nightlife',
            ]),
            'budget_tier'          => fake()->randomElement(['free', 'low', 'medium', 'high']),
            'duration_min_minutes' => 30,
            'duration_max_minutes' => 120,
            'best_time_of_day'     => fake()->randomElement(['morning', 'afternoon', 'evening', 'anytime']),
            'physical_difficulty'  => fake()->randomElement(['easy', 'moderate', 'challenging']),
            'popularity_score'     => fake()->numberBetween(10, 90),
            'safety_status'        => 'open',
            'status'               => 'Approved',
            'scores'               => [
                'history_score'       => fake()->randomFloat(2, 0.1, 1.0),
                'culture_score'       => fake()->randomFloat(2, 0.1, 1.0),
                'nature_score'        => fake()->randomFloat(2, 0.1, 1.0),
                'family_score'        => fake()->randomFloat(2, 0.1, 1.0),
                'romantic_score'      => fake()->randomFloat(2, 0.1, 1.0),
                'adventure_score'     => fake()->randomFloat(2, 0.1, 1.0),
                'food_score'          => fake()->randomFloat(2, 0.1, 1.0),
                'religious_score'     => fake()->randomFloat(2, 0.1, 1.0),
                'entertainment_score' => fake()->randomFloat(2, 0.1, 1.0),
                'lifestyle_score'     => fake()->randomFloat(2, 0.1, 1.0),
            ],
            'group_suitability'    => [
                'solo'        => fake()->randomFloat(2, 0.1, 1.0),
                'couple'      => fake()->randomFloat(2, 0.1, 1.0),
                'family'      => fake()->randomFloat(2, 0.1, 1.0),
                'friends'     => fake()->randomFloat(2, 0.1, 1.0),
                'large_group' => fake()->randomFloat(2, 0.1, 1.0),
            ],
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => 'Pending']);
    }

    public function closed(): static
    {
        return $this->state(['safety_status' => 'temporarily_closed']);
    }

    public function inGovernorate(string $governorate): static
    {
        return $this->state(['governorate' => $governorate]);
    }

    public function withBudget(string $tier): static
    {
        return $this->state(['budget_tier' => $tier]);
    }

    public function ofCategory(string $category): static
    {
        return $this->state(['category' => $category]);
    }
}
