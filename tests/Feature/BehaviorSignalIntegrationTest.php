<?php

namespace Tests\Feature;

use App\Models\ChatSession;
use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BehaviorSignalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_favorite_lifecycle_keeps_history_and_uses_latest_state(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();
        $headers = $this->jwtHeaders($user);

        $this->postJson("/api/favorites/{$place->id}", [], $headers)->assertOk();
        $this->postJson("/api/favorites/{$place->id}", [], $headers)->assertOk();
        $this->getJson('/api/favorites', $headers)->assertJsonCount(1, 'data');

        $this->deleteJson("/api/favorites/{$place->id}", [], $headers)->assertOk();
        $this->getJson('/api/favorites', $headers)->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('user_interactions', [
            'user_id' => $user->id,
            'place_id' => $place->id,
            'interaction_type' => 'favorite_add',
        ]);
        $this->assertDatabaseHas('user_interactions', [
            'user_id' => $user->id,
            'place_id' => $place->id,
            'interaction_type' => 'favorite_remove',
            'weight' => 0,
        ]);
        $this->assertDatabaseCount('user_interactions', 2);
    }

    public function test_place_view_is_authenticated_and_deduplicated_within_window(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();

        $this->getJson("/api/places/{$place->id}")->assertOk();
        $this->assertDatabaseCount('user_interactions', 0);

        $headers = [...$this->jwtHeaders($user), 'X-Session-Id' => 'session-1'];
        $this->getJson("/api/places/{$place->id}", $headers)->assertOk();
        $this->getJson("/api/places/{$place->id}", $headers)->assertOk();

        $this->assertDatabaseCount('user_interactions', 1);
        $this->assertDatabaseHas('user_interactions', [
            'interaction_type' => 'place_view',
            'source' => 'places.show',
            'session_id' => 'session-1',
        ]);
    }

    public function test_search_records_query_metadata_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Place::factory()->create(['name_en' => 'Damascus Museum']);

        $this->getJson('/api/places/search?q=Damascus', $this->jwtHeaders($user))->assertOk();

        $interaction = UserInteraction::where('interaction_type', 'search')->firstOrFail();
        $this->assertNull($interaction->place_id);
        $this->assertSame('Damascus', $interaction->metadata['query']);
        $this->assertSame(1, $interaction->metadata['result_count']);
    }

    public function test_client_event_uuid_makes_retries_idempotent(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();
        $eventUuid = (string) Str::uuid();
        $payload = [
            'place_id' => $place->id,
            'interaction_type' => 'place_click',
            'event_uuid' => $eventUuid,
            'duration_ms' => 1200,
        ];

        $first = $this->postJson('/api/recommendation/interactions', $payload, $this->jwtHeaders($user));
        $second = $this->postJson('/api/recommendation/interactions', $payload, $this->jwtHeaders($user));

        $first->assertCreated();
        $second->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));
        $this->assertDatabaseCount('user_interactions', 1);
        $this->assertDatabaseHas('user_interactions', [
            'event_uuid' => $eventUuid,
            'duration_ms' => 1200,
        ]);
    }

    public function test_plan_changes_and_share_record_expected_signals(): void
    {
        $user = User::factory()->create();
        $placeA = Place::factory()->create();
        $placeB = Place::factory()->create();
        $headers = $this->jwtHeaders($user);

        $planId = $this->postJson('/api/plans', [
            'title' => 'Signal Plan',
            'governorate' => 'Damascus',
            'items' => [[
                'place_id' => $placeA->id,
                'day_number' => 1,
                'visit_order' => 1,
            ]],
        ], $headers)->assertCreated()->json('data.id');

        $this->putJson("/api/plans/{$planId}", [
            'items' => [[
                'place_id' => $placeB->id,
                'day_number' => 1,
                'visit_order' => 1,
            ]],
        ], $headers)->assertOk();
        $this->postJson("/api/plans/{$planId}/share", [], $headers)->assertOk();

        $this->assertDatabaseHas('user_interactions', ['place_id' => $placeA->id, 'interaction_type' => 'itinerary_add']);
        $this->assertDatabaseHas('user_interactions', ['place_id' => $placeA->id, 'interaction_type' => 'itinerary_remove', 'weight' => 0]);
        $this->assertDatabaseHas('user_interactions', ['place_id' => $placeB->id, 'interaction_type' => 'itinerary_add']);
        $this->assertDatabaseHas('user_interactions', ['place_id' => $placeB->id, 'interaction_type' => 'share', 'source' => 'plans.share']);
    }

    public function test_chat_only_records_an_explicit_verified_behavior_action(): void
    {
        $user = User::factory()->create();
        $place = Place::factory()->create();
        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'Signals',
            'language' => 'ar',
            'status' => 'active',
        ]);
        $headers = $this->jwtHeaders($user);

        $this->postJson("/api/chat-sessions/{$session->id}/messages", [
            'content' => 'Tell me about this place',
            'place_id' => $place->id,
        ], $headers)->assertCreated();
        $this->assertDatabaseCount('user_interactions', 0);

        $this->postJson("/api/chat-sessions/{$session->id}/messages", [
            'content' => 'I opened this place',
            'place_id' => $place->id,
            'metadata' => ['behavior_action' => 'place_view'],
        ], $headers)->assertCreated();

        $this->assertDatabaseHas('user_interactions', [
            'place_id' => $place->id,
            'interaction_type' => 'place_view',
            'source' => 'chat.message',
        ]);
    }
}
