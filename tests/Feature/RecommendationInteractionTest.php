<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecommendationInteractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_recommendation_tracking(): void
    {
        $this->postJson('/api/recommendation/interactions', [])->assertUnauthorized();
        $this->getJson('/api/recommendation/behavior-profile')->assertUnauthorized();
    }

    public function test_authenticated_user_can_record_place_view(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();

        $response = $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'place_id' => $place->id,
            'interaction_type' => 'place_view',
            'source' => 'place.show',
            'metadata' => ['duration_seconds' => 42],
        ], $this->jwtHeaders($user));

        $response->assertCreated()
            ->assertJsonPath('data.interaction_type', 'place_view')
            ->assertJsonPath('data.place_id', $place->id);

        $this->assertDatabaseHas('user_interactions', [
            'user_id' => $user->id,
            'place_id' => $place->id,
            'interaction_type' => 'place_view',
            'source' => 'place.show',
        ]);
    }

    public function test_authenticated_user_can_record_recommendation_click(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create([
            'status' => 'Approved',
            'safety_status' => 'open',
        ]);
        $recommendation = $this->getJson('/api/recommendations?limit=1', $this->jwtHeaders($user))
            ->assertOk()
            ->json();

        $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'place_id' => $recommendation['data'][0]['place']['id'],
            'interaction_type' => 'recommendation_click',
            'source' => 'recommendations.index',
            'request_uuid' => $recommendation['request_uuid'],
            'result_uuid' => $recommendation['data'][0]['result_uuid'],
        ], $this->jwtHeaders($user))->assertCreated();

        $this->assertDatabaseHas('user_interactions', [
            'user_id' => $user->id,
            'place_id' => $recommendation['data'][0]['place']['id'],
            'interaction_type' => 'recommendation_click',
        ]);
    }

    public function test_search_interaction_can_be_recorded_without_place_id(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'interaction_type' => 'search',
            'source' => 'places.search',
            'metadata' => ['query' => 'Hama'],
        ], $this->jwtHeaders($user))->assertCreated();

        $this->assertDatabaseHas('user_interactions', [
            'user_id' => $user->id,
            'interaction_type' => 'search',
            'place_id' => null,
        ]);
    }

    public function test_place_related_interaction_fails_without_place_id(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'interaction_type' => 'place_click',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_invalid_interaction_type_fails(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'interaction_type' => 'like',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_behavior_profile_returns_expected_structure(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->withScores(['history_score' => 80])->create();

        UserInteraction::create([
            'user_id' => $user->id,
            'place_id' => $place->id,
            'interaction_type' => 'place_view',
            'action' => 'view',
            'weight' => 1,
            'metadata' => [],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/recommendation/behavior-profile', $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonStructure([
                'user_id',
                'user_state',
                'behavior_profile',
                'profile_dimensions',
                'preference_profile',
                'top_interests',
                'interactions_count',
                'effective_interactions_count',
                'confidence',
                'signal_summary',
                'interaction_weights_version',
                'weight_versions',
                'time_decay',
            ]);
    }
}
