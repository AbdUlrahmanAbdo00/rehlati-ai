<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\RecommendationRequest;
use App\Models\User;
use App\Services\Recommendations\RecommendationTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecommendationTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendation_request_and_ranked_results_are_persisted(): void
    {
        $user = User::factory()->create();
        Place::factory()->count(3)->create();
        $requestUuid = (string) Str::uuid();

        $response = $this->getJson('/api/recommendations?limit=2', [
            ...$this->jwtHeaders($user),
            'X-Request-UUID' => $requestUuid,
        ])->assertOk()
            ->assertHeader('X-Request-UUID', $requestUuid)
            ->assertJsonPath('request_uuid', $requestUuid)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure([
                'request_uuid',
                'fallback_used',
                'data' => [[
                    'result_uuid',
                    'raw_rank',
                    'final_rank',
                    'raw_score',
                    'final_score',
                    'score_breakdown',
                    'reason_codes',
                ]],
                'meta' => ['candidate_count', 'duration_ms'],
            ]);

        $tracked = RecommendationRequest::where('request_uuid', $requestUuid)->firstOrFail();
        $this->assertSame('success', $tracked->status);
        $this->assertTrue($tracked->fallback_used);
        $this->assertSame(3, $tracked->candidate_count);
        $this->assertSame(2, $tracked->result_count);
        $this->assertSame($requestUuid, $tracked->context['downstream_request_uuid']);
        $this->assertCount(2, $tracked->results);
        $this->assertSame(
            $response->json('data.0.result_uuid'),
            $tracked->results()->orderBy('final_rank')->value('result_uuid')
        );
    }

    public function test_request_uuid_cannot_be_reused_for_a_new_recommendation_request(): void
    {
        $user = User::factory()->create();
        Place::factory()->create();
        $requestUuid = (string) Str::uuid();
        $headers = [...$this->jwtHeaders($user), 'X-Request-UUID' => $requestUuid];

        $this->getJson('/api/recommendations', $headers)->assertOk();
        $this->getJson('/api/recommendations', $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request_uuid']);
    }

    public function test_visible_impressions_are_idempotent_and_linked_to_results(): void
    {
        $user = User::factory()->create();
        Place::factory()->count(2)->create();
        $headers = $this->jwtHeaders($user);
        $recommendation = $this->getJson('/api/recommendations?limit=2', $headers)->json();
        $payload = [
            'request_uuid' => $recommendation['request_uuid'],
            'event_uuid' => (string) Str::uuid(),
            'source' => 'recommendations.list',
            'impressions' => collect($recommendation['data'])->map(fn (array $item, int $index) => [
                'result_uuid' => $item['result_uuid'],
                'event_uuid' => (string) Str::uuid(),
                'position' => $index + 1,
            ])->all(),
        ];

        $this->postJson('/api/recommendations/impressions', $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.impressions_count', 2)
            ->assertJsonPath('data.idempotent_replay', false);
        $this->postJson('/api/recommendations/impressions', $payload, $headers)
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        $this->assertDatabaseCount('recommendation_impression_batches', 1);
        $this->assertDatabaseCount('user_interactions', 2);
        $this->assertDatabaseMissing('user_interactions', ['recommendation_result_id' => null]);
        $this->assertDatabaseMissing('user_interactions', ['impression_batch_id' => null]);
    }

    public function test_recommendation_click_is_attributed_and_metrics_calculate_ctr(): void
    {
        $user = User::factory()->create();
        Place::factory()->create();
        $headers = $this->jwtHeaders($user);
        $recommendation = $this->getJson('/api/recommendations?limit=1', $headers)->json();
        $item = $recommendation['data'][0];

        $this->postJson('/api/recommendations/impressions', [
            'request_uuid' => $recommendation['request_uuid'],
            'event_uuid' => (string) Str::uuid(),
            'impressions' => [[
                'result_uuid' => $item['result_uuid'],
                'event_uuid' => (string) Str::uuid(),
                'position' => 1,
            ]],
        ], $headers)->assertCreated();

        $this->postJson('/api/recommendation/interactions', [
            'event_uuid' => (string) Str::uuid(),
            'place_id' => $item['place']['id'],
            'interaction_type' => 'recommendation_click',
            'request_uuid' => $recommendation['request_uuid'],
            'result_uuid' => $item['result_uuid'],
        ], $headers)->assertCreated()
            ->assertJsonPath('data.request_uuid', $recommendation['request_uuid'])
            ->assertJsonPath('data.result_uuid', $item['result_uuid']);

        $this->getJson('/api/recommendations/metrics', $headers)
            ->assertOk()
            ->assertJsonPath('data.requests', 1)
            ->assertJsonPath('data.impressions', 1)
            ->assertJsonPath('data.clicks', 1)
            ->assertJsonPath('data.ctr', 1);
    }

    public function test_another_user_cannot_attribute_events_to_a_foreign_request(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Place::factory()->create();
        $recommendation = $this->getJson('/api/recommendations?limit=1', $this->jwtHeaders($owner))->json();

        $this->postJson('/api/recommendations/impressions', [
            'request_uuid' => $recommendation['request_uuid'],
            'event_uuid' => (string) Str::uuid(),
            'impressions' => [[
                'result_uuid' => $recommendation['data'][0]['result_uuid'],
                'event_uuid' => (string) Str::uuid(),
            ]],
        ], $this->jwtHeaders($otherUser))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request_uuid']);
    }

    public function test_favorite_and_plan_conversions_are_attributed_to_the_recommendation_result(): void
    {
        $user = User::factory()->create();
        Place::factory()->create();
        $headers = $this->jwtHeaders($user);
        $recommendation = $this->getJson('/api/recommendations?limit=1', $headers)->json();
        $item = $recommendation['data'][0];
        $attributionHeaders = [
            ...$headers,
            'X-Recommendation-Request-UUID' => $recommendation['request_uuid'],
            'X-Recommendation-Result-UUID' => $item['result_uuid'],
        ];

        $this->postJson('/api/favorites/'.$item['place']['id'], [], $attributionHeaders)->assertOk();
        $this->postJson('/api/plans', [
            'title' => 'Attributed recommendation plan',
            'governorate' => $item['place']['governorate'],
            'items' => [[
                'place_id' => $item['place']['id'],
                'day_number' => 1,
                'visit_order' => 1,
                'recommendation_request_uuid' => $recommendation['request_uuid'],
                'recommendation_result_uuid' => $item['result_uuid'],
            ]],
        ], $headers)->assertCreated();

        $requestId = RecommendationRequest::where('request_uuid', $recommendation['request_uuid'])->value('id');
        $resultId = RecommendationRequest::findOrFail($requestId)->results()->value('id');
        $this->assertDatabaseHas('user_interactions', [
            'interaction_type' => 'favorite_add',
            'recommendation_request_id' => $requestId,
            'recommendation_result_id' => $resultId,
        ]);
        $this->assertDatabaseHas('user_interactions', [
            'interaction_type' => 'itinerary_add',
            'recommendation_request_id' => $requestId,
            'recommendation_result_id' => $resultId,
        ]);
    }

    public function test_failed_scoring_is_persisted_and_structurally_logged(): void
    {
        $requestUuid = (string) Str::uuid();
        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'recommendation.failed'
                && $context['request_uuid'] === $requestUuid
                && isset($context['duration_ms'], $context['error_code'])
            );
        $user = User::factory()->create();
        Place::factory()->create();
        Config::set('recommendations.algorithms.rule_v1.weights', []);

        try {
            app(RecommendationTrackingService::class)->generate($user, [], 'rule_v1', $requestUuid, 20);
            $this->fail('Expected invalid scoring configuration to throw an exception.');
        } catch (\Throwable) {
            // The tracking row and log are the behavior under test.
        }

        $this->assertDatabaseHas('recommendation_requests', [
            'request_uuid' => $requestUuid,
            'status' => 'failed',
            'fallback_used' => false,
        ]);
    }
}
