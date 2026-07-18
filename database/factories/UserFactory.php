<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name'         => fake()->name(),
            'email'        => fake()->unique()->safeEmail(),
            'phone_number' => null,
            'age'          => fake()->numberBetween(18, 65),
            'gender'       => fake()->randomElement(['male', 'female', 'other']),
            'avatar_url'   => null,
            'role'         => 'User',
            'is_verified'  => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => 'Admin']);
    }

    public function unverified(): static
    {
        return $this->state(['is_verified' => false]);
    }

    public function phoneOnly(): static
    {
        return $this->state([
            'email'        => null,
            'phone_number' => fake()->numerify('+963#########'),
        ]);
    }
}
