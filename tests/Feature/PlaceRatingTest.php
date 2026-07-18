<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaceRatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_rating_extends_google_aggregate_without_overwriting_google_values(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create([
            'google_rating' => 5.0,
            'google_reviews_count' => 1000,
        ]);

        $this->putJson("/api/places/{$place->id}/rating", [
            'rating' => 5,
            'review_text' => 'Excellent place',
        ], $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('aggregate.google_rating', 5)
            ->assertJsonPath('aggregate.google_reviews_count', 1000)
            ->assertJsonPath('aggregate.combined_rating', 5)
            ->assertJsonPath('aggregate.combined_reviews_count', 1001);

        $place->refresh();
        $this->assertSame(5.0, $place->google_rating);
        $this->assertSame(1000, $place->google_reviews_count);
        $this->assertSame(5.0, $place->combined_rating);
        $this->assertSame(1001, $place->combined_reviews_count);
        $this->assertDatabaseHas('user_interactions', ['interaction_type' => 'rating_create']);
        $this->assertDatabaseHas('user_interactions', ['interaction_type' => 'review_create']);
    }

    public function test_weighted_rating_is_recalculated_after_update_and_delete(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create([
            'google_rating' => 4.0,
            'google_reviews_count' => 9,
        ]);
        $headers = $this->jwtHeaders($user);

        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 5], $headers)
            ->assertJsonPath('aggregate.combined_rating', 4.1)
            ->assertJsonPath('aggregate.combined_reviews_count', 10);

        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 1], $headers)
            ->assertJsonPath('aggregate.combined_rating', 3.7)
            ->assertJsonPath('aggregate.combined_reviews_count', 10);

        $this->deleteJson("/api/places/{$place->id}/rating", [], $headers)
            ->assertOk()
            ->assertJsonPath('aggregate.combined_rating', 4)
            ->assertJsonPath('aggregate.combined_reviews_count', 9);
    }

    public function test_each_user_has_only_one_rating_per_place(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();
        $headers = $this->jwtHeaders($user);

        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 2], $headers)->assertOk();
        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 4], $headers)->assertOk();

        $this->assertDatabaseCount('place_ratings', 1);
        $this->assertDatabaseHas('place_ratings', ['user_id' => $user->id, 'place_id' => $place->id, 'rating' => 4]);
    }

    public function test_recommendation_rating_component_uses_the_combined_aggregate(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->withScores([])->create([
            'google_rating' => 4.0,
            'google_reviews_count' => 1,
            'popularity_score' => 50,
        ]);

        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 5], $this->jwtHeaders($user))->assertOk();

        $this->getJson('/api/recommendations?limit=1', $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('data.0.score_breakdown.google_rating', 0.9);
    }

    public function test_rating_write_endpoints_require_authentication(): void
    {
        $place = Place::factory()->create();

        $this->putJson("/api/places/{$place->id}/rating", ['rating' => 5])->assertUnauthorized();
        $this->deleteJson("/api/places/{$place->id}/rating")->assertUnauthorized();
    }
}
