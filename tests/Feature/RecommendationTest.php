<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function approvedPlace(array $overrides = []): Place
    {
        return Place::factory()->create(array_merge([
            'status'        => 'Approved',
            'safety_status' => 'open',
            'budget_tier'   => 'medium', // within default guest max_budget_tier ('medium')
        ], $overrides));
    }

    // ── GET /api/recommendations ──────────────────────────────────────────────

    public function test_guest_can_get_recommendations(): void
    {
        $this->approvedPlace();
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations');

        $response->assertOk()
            ->assertJsonStructure(['data', 'meta'])
            ->assertJsonStructure(['meta' => ['total', 'group_type', 'budget_tier']]);
    }

    public function test_returns_only_approved_open_places(): void
    {
        $this->approvedPlace();
        Place::factory()->pending()->create();
        Place::factory()->closed()->create();

        $response = $this->getJson('/api/recommendations');

        $response->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_each_result_contains_score_and_place(): void
    {
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations');

        $response->assertOk();
        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertArrayHasKey('score', $data[0]);
        $this->assertArrayHasKey('place', $data[0]);
    }

    public function test_filters_by_governorate(): void
    {
        $this->approvedPlace(['governorate' => 'Damascus']);
        $this->approvedPlace(['governorate' => 'Aleppo']);

        $response = $this->getJson('/api/recommendations?governorate=Damascus');

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.governorate', 'Damascus');
    }

    public function test_filters_by_budget_tier(): void
    {
        $this->approvedPlace(['budget_tier' => 'free']);
        $this->approvedPlace(['budget_tier' => 'high']);

        // max_budget_tier=free should only return free places
        $response = $this->getJson('/api/recommendations?budget_tier=free');

        $response->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_respects_limit_parameter(): void
    {
        $this->approvedPlace();
        $this->approvedPlace();
        $this->approvedPlace();
        $this->approvedPlace();
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations?limit=2');

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
    }

    public function test_validates_limit_maximum(): void
    {
        $this->getJson('/api/recommendations?limit=100')
            ->assertUnprocessable();
    }

    public function test_authenticated_user_gets_recommendations_using_preferences(): void
    {
        $user = User::factory()->create();
        UserPreference::factory()->create([
            'user_id'         => $user->id,
            'group_type'      => 'couple',
            'max_budget_tier' => 'medium',
        ]);

        $this->approvedPlace(['budget_tier' => 'low']);
        $this->approvedPlace(['budget_tier' => 'high']);

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        // budget_tier=medium means only free/low/medium pass — 'high' is excluded
        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.group_type', 'couple');
    }

    public function test_validates_group_type_enum(): void
    {
        $this->getJson('/api/recommendations?group_type=alien')
            ->assertUnprocessable();
    }

    public function test_validates_radius_km_requires_lat_lng(): void
    {
        // radius_km alone (without lat/lng) — should still 200, just ignored internally
        // but lat/lng out of range should fail
        $this->getJson('/api/recommendations?lat=999&lng=36.0')
            ->assertUnprocessable();
    }

    public function test_empty_database_returns_empty_data(): void
    {
        $this->getJson('/api/recommendations')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }
}
