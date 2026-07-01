<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPreferenceTest extends TestCase
{
    use RefreshDatabase;

    // ── GET /api/preferences ──────────────────────────────────────────────────

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/preferences')->assertUnauthorized();
    }

    public function test_show_returns_existing_preferences(): void
    {
        $user = User::factory()->create();
        UserPreference::factory()->create([
            'user_id'         => $user->id,
            'group_type'      => 'family',
            'max_budget_tier' => 'low',
            'w_historical'    => 0.9,
        ]);

        $response = $this->getJson('/api/preferences', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.group_type', 'family')
            ->assertJsonPath('data.max_budget_tier', 'low')
            ->assertJsonPath('data.w_historical', 0.9);
    }

    public function test_show_creates_defaults_when_no_preferences_exist(): void
    {
        $user = User::factory()->create();

        $response = $this->getJson('/api/preferences', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonStructure(['data' => ['group_type', 'max_budget_tier', 'w_historical']]);

        $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id]);
    }

    // ── POST /api/preferences ─────────────────────────────────────────────────

    public function test_upsert_requires_authentication(): void
    {
        $this->postJson('/api/preferences', [])->assertUnauthorized();
    }

    public function test_upsert_saves_preferences(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/preferences', [
            'group_type'      => 'couple',
            'max_budget_tier' => 'high',
            'w_historical'    => 0.8,
            'w_nature'        => 0.7,
            'has_children'    => false,
            'trip_days'       => 5,
        ], $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('data.group_type', 'couple')
            ->assertJsonPath('data.max_budget_tier', 'high');

        $this->assertDatabaseHas('user_preferences', [
            'user_id'         => $user->id,
            'group_type'      => 'couple',
            'max_budget_tier' => 'high',
        ]);
    }

    public function test_upsert_updates_existing_preferences(): void
    {
        $user = User::factory()->create();
        UserPreference::factory()->create(['user_id' => $user->id, 'group_type' => 'solo']);

        $this->postJson('/api/preferences', [
            'group_type' => 'friends',
        ], $this->jwtHeaders($user))->assertOk();

        $this->assertDatabaseHas('user_preferences', [
            'user_id'    => $user->id,
            'group_type' => 'friends',
        ]);
        $this->assertDatabaseCount('user_preferences', 1);
    }

    public function test_upsert_validates_weight_range(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/preferences', [
            'w_historical' => 1.5,
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_upsert_validates_group_type_enum(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/preferences', [
            'group_type' => 'strangers',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_upsert_validates_budget_tier_enum(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/preferences', [
            'max_budget_tier' => 'unlimited',
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }

    public function test_upsert_validates_age_range(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/preferences', [
            'age' => 200,
        ], $this->jwtHeaders($user))->assertUnprocessable();
    }
}
