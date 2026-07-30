<?php

namespace Tests\Feature;

use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function approvedPlace(array $overrides = []): Place
    {
        return Place::factory()->create(array_merge([
            'status' => 'Approved',
            'safety_status' => 'open',
        ], $overrides));
    }

    public function test_unauthenticated_users_cannot_access_recommendations(): void
    {
        $this->getJson('/api/recommendations')->assertUnauthorized();
    }

    public function test_recommendations_endpoint_returns_ranked_places_with_algorithm_metadata(): void
    {
        $user = User::factory()->create();
        $this->approvedPlace();
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('algorithm_version', 'rule_v1')
            ->assertJsonStructure([
                'algorithm_version',
                'algorithm_name',
                'interaction_weights_version',
                'user_state',
                'profile_confidence',
                'data' => [[
                    'raw_score',
                    'final_score',
                    'score',
                    'raw_rank',
                    'final_rank',
                    'reason_codes',
                    'score_breakdown' => [
                        'behavior_match',
                        'preference_match',
                        'personalization_match',
                        'place_quality',
                        'popularity',
                        'google_rating',
                        'diversity_bonus',
                    ],
                    'place',
                ]],
                'meta' => [
                    'total',
                    'limit',
                    'city',
                    'governorate',
                    'category',
                    'budget_tier',
                ],
            ]);
    }

    public function test_valid_algorithm_parameter_is_accepted(): void
    {
        $user = User::factory()->create();
        $this->approvedPlace();

        $this->getJson('/api/recommendations?algorithm=rule_v2_behavior_focused', $this->jwtHeaders($user))
            ->assertOk()
            ->assertJsonPath('algorithm_version', 'rule_v2_behavior_focused');
    }

    public function test_invalid_algorithm_parameter_returns_validation_error(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/recommendations?algorithm=unknown_rule', $this->jwtHeaders($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['algorithm']);
    }

    public function test_algorithms_endpoint_lists_available_algorithms(): void
    {
        $user = User::factory()->create();

        $response = $this->getJson('/api/recommendations/algorithms', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('default_algorithm', 'rule_v1')
            ->assertJsonPath('interaction_weights_version', 'interaction_v1')
            ->assertJsonStructure([
                'default_algorithm',
                'interaction_weights_version',
                'algorithms' => [[
                    'key',
                    'name',
                    'description',
                    'weights',
                ]],
            ]);
    }

    public function test_behavior_profile_affects_ranking(): void
    {
        $user = User::factory()->create();

        $historical = $this->approvedPlace([
            'category' => 'Historical',
            'google_rating' => 4.0,
            'popularity_score' => 55,
            'scores' => [
                'history_score' => 95,
                'nature_score' => 10,
                'family_score' => 10,
                'romantic_score' => 10,
                'culture_score' => 85,
                'food_score' => 10,
                'shopping_score' => 10,
                'photography_score' => 20,
                'adventure_score' => 10,
                'crowdedness_score' => 30,
            ],
        ]);

        $nature = $this->approvedPlace([
            'category' => 'Nature',
            'google_rating' => 4.0,
            'popularity_score' => 55,
            'scores' => [
                'history_score' => 10,
                'nature_score' => 95,
                'family_score' => 10,
                'romantic_score' => 10,
                'culture_score' => 20,
                'food_score' => 10,
                'shopping_score' => 10,
                'photography_score' => 20,
                'adventure_score' => 10,
                'crowdedness_score' => 30,
            ],
        ]);

        UserInteraction::create([
            'user_id' => $user->id,
            'place_id' => $historical->id,
            'interaction_type' => 'place_view',
            'action' => 'view',
            'weight' => 1,
            'metadata' => [],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        UserInteraction::create([
            'user_id' => $user->id,
            'place_id' => $historical->id,
            'interaction_type' => 'place_click',
            'action' => 'select',
            'weight' => 2,
            'metadata' => [],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        $response->assertOk();
        $this->assertEquals($historical->id, $response->json('data.0.place.id'));
        $this->assertGreaterThan(
            $response->json('data.1.score_breakdown.behavior_match'),
            $response->json('data.0.score_breakdown.behavior_match')
        );
    }

    public function test_cold_start_user_still_gets_recommendations(): void
    {
        $user = User::factory()->create();
        $this->approvedPlace();
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_google_rating_affects_score(): void
    {
        $user = User::factory()->create();

        $highRating = $this->approvedPlace([
            'google_rating' => 5.0,
            'popularity_score' => 60,
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 70),
        ]);

        $lowRating = $this->approvedPlace([
            'google_rating' => 2.0,
            'popularity_score' => 60,
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 70),
        ]);

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        $response->assertOk();
        $this->assertEquals($highRating->id, $response->json('data.0.place.id'));
        $this->assertGreaterThan(
            $response->json('data.1.score_breakdown.google_rating'),
            $response->json('data.0.score_breakdown.google_rating')
        );
    }

    public function test_popularity_affects_score(): void
    {
        $user = User::factory()->create();

        $popular = $this->approvedPlace([
            'google_rating' => 3.5,
            'popularity_score' => 95,
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 70),
        ]);

        $lessPopular = $this->approvedPlace([
            'google_rating' => 3.5,
            'popularity_score' => 20,
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 70),
        ]);

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user));

        $response->assertOk();
        $this->assertEquals($popular->id, $response->json('data.0.place.id'));
        $this->assertGreaterThan(
            $response->json('data.1.score_breakdown.popularity'),
            $response->json('data.0.score_breakdown.popularity')
        );
    }

    public function test_filters_work(): void
    {
        $user = User::factory()->create();
        $matching = $this->approvedPlace([
            'city' => 'Damascus',
            'governorate' => 'Damascus',
            'category' => 'Historical',
            'budget_tier' => 'medium',
        ]);
        $this->approvedPlace([
            'city' => 'Aleppo',
            'governorate' => 'Aleppo',
            'category' => 'Nature',
            'budget_tier' => 'high',
        ]);

        $response = $this->getJson('/api/recommendations?city=Damascus&governorate=Damascus&category=Historical&budget_tier=medium', $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.place.id', $matching->id);
    }

    public function test_limit_filter_works(): void
    {
        $user = User::factory()->create();
        $this->approvedPlace();
        $this->approvedPlace();
        $this->approvedPlace();

        $response = $this->getJson('/api/recommendations?limit=2', $this->jwtHeaders($user));

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        $response->assertJsonPath('meta.limit', 2);
    }

    public function test_preference_cold_start_uses_stated_category_preferences(): void
    {
        $pureUser = User::factory()->create();
        $preferenceUser = User::factory()->create();
        UserPreference::create([
            'user_id' => $preferenceUser->id,
            'w_historical' => 1,
            'w_nature' => 0,
        ]);

        $historical = $this->approvedPlace([
            'category' => 'Historical',
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 60),
            'popularity_score' => 50,
            'google_rating' => 3,
        ]);
        $nature = $this->approvedPlace([
            'category' => 'Nature',
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 90),
            'popularity_score' => 50,
            'google_rating' => 3,
        ]);

        $this->getJson('/api/recommendations', $this->jwtHeaders($pureUser))
            ->assertOk()
            ->assertJsonPath('user_state', 'pure_cold_start')
            ->assertJsonPath('data.0.place.id', $nature->id);

        $this->getJson('/api/recommendations', $this->jwtHeaders($preferenceUser))
            ->assertOk()
            ->assertJsonPath('user_state', 'preference_cold_start')
            ->assertJsonPath('data.0.place.id', $historical->id)
            ->assertJsonPath('data.0.reason_codes.0', 'matches_stated_preferences');
    }

    public function test_diversity_reranking_preserves_raw_and_final_ranks(): void
    {
        $user = User::factory()->create();
        $this->approvedPlace([
            'category' => 'Historical',
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 90),
            'popularity_score' => 90,
            'google_rating' => 4.5,
        ]);
        $secondHistorical = $this->approvedPlace([
            'category' => 'Historical',
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 88),
            'popularity_score' => 88,
            'google_rating' => 4.4,
        ]);
        $nature = $this->approvedPlace([
            'category' => 'Nature',
            'scores' => array_fill_keys(array_values(Place::SCORE_KEYS), 84),
            'popularity_score' => 84,
            'google_rating' => 4.2,
        ]);

        $response = $this->getJson('/api/recommendations', $this->jwtHeaders($user))->assertOk();

        $natureItem = collect($response->json('data'))->firstWhere('place.id', $nature->id);
        $historicalItem = collect($response->json('data'))->firstWhere('place.id', $secondHistorical->id);
        $this->assertSame(3, $natureItem['raw_rank']);
        $this->assertSame(2, $natureItem['final_rank']);
        $this->assertSame(2, $historicalItem['raw_rank']);
        $this->assertSame(3, $historicalItem['final_rank']);
        $this->assertContains('category_diversity', $natureItem['reason_codes']);
    }

    public function test_inspiration_context_is_accepted_by_the_recommendations_endpoint(): void
    {
        $user = User::factory()->create();

        $nature = $this->approvedPlace([
            'category' => 'Nature',
            'google_rating' => 3.5,
            'popularity_score' => 55,
            'budget_tier' => 'medium',
            'scores' => [
                'history_score' => 20,
                'nature_score' => 80,
                'family_score' => 30,
                'romantic_score' => 20,
                'culture_score' => 30,
                'food_score' => 20,
                'shopping_score' => 10,
                'photography_score' => 85,
                'adventure_score' => 70,
                'crowdedness_score' => 25,
            ],
        ]);
        $historical = $this->approvedPlace([
            'category' => 'Historical',
            'google_rating' => 3.5,
            'popularity_score' => 55,
            'budget_tier' => 'medium',
            'scores' => [
                'history_score' => 80,
                'nature_score' => 20,
                'family_score' => 30,
                'romantic_score' => 20,
                'culture_score' => 30,
                'food_score' => 20,
                'shopping_score' => 10,
                'photography_score' => 30,
                'adventure_score' => 20,
                'crowdedness_score' => 25,
            ],
        ]);

        $fakeSemanticSearch = new class($nature->id, $historical->id) implements PlaceSemanticSearch {
            public array $lastCall = [];

            public function __construct(
                private readonly int $natureId,
                private readonly int $historicalId,
            ) {}

            public function search(string $query, int $limit = 20, array $filters = []): \Illuminate\Support\Collection
            {
                $this->lastCall = compact('query', 'limit', 'filters');

                return collect([
                    (object) [
                        'place_id' => $this->natureId,
                        'semantic_similarity' => 0.96,
                    ],
                    (object) [
                        'place_id' => $this->historicalId,
                        'semantic_similarity' => 0.18,
                    ],
                ]);
            }
        };

        $this->app->instance(PlaceSemanticSearch::class, $fakeSemanticSearch);

        $query = http_build_query([
            'inspiration_text' => 'I want green mountains, photography, and a medium budget trip away from work pressure',
            'inspiration' => [
                'travel_motivation' => 'relaxation',
                'environment_preference' => 'green mountains',
                'weather_preference' => 'sunny and warm',
                'exploration_level' => 'hidden gems',
                'special_interests' => ['photography'],
                'budget_tier' => 'medium',
            ],
        ]);

        $response = $this->getJson('/api/recommendations?'.$query, $this->jwtHeaders($user));

        $response->assertOk()
            ->assertJsonPath('inspiration_used', true)
            ->assertJsonPath('semantic_candidate_count', 2)
            ->assertJsonPath('data.0.place.id', $nature->id)
            ->assertJsonPath('data.0.score_breakdown.semantic_match', 0.96);
        $this->assertStringContainsString('green mountains', (string) $response->json('semantic_query'));
        $this->assertSame('medium', $fakeSemanticSearch->lastCall['filters']['budget_tier'] ?? null);
    }
}
