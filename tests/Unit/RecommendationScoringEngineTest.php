<?php

namespace Tests\Unit;

use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use App\Services\Recommendations\RecommendationScoringEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RecommendationScoringEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_engine_uses_config_weights_for_algorithm_versions(): void
    {
        $original = config('recommendations');

        try {
            Config::set('recommendations', [
                'default_algorithm' => 'behavior_only',
                'algorithms' => [
                    'behavior_only' => [
                        'name' => 'Behavior Only',
                        'description' => 'Uses only behavior match.',
                        'weights' => [
                            'behavior_match' => 1,
                            'place_quality' => 0,
                            'popularity' => 0,
                            'google_rating' => 0,
                            'diversity_bonus' => 0,
                        ],
                    ],
                    'quality_only' => [
                        'name' => 'Quality Only',
                        'description' => 'Uses only place quality.',
                        'weights' => [
                            'behavior_match' => 0,
                            'place_quality' => 1,
                            'popularity' => 0,
                            'google_rating' => 0,
                            'diversity_bonus' => 0,
                        ],
                    ],
                ],
            ]);

            $user = User::factory()->create();

            $behaviorPlace = Place::factory()->withScores([
                'history_score' => 100,
                'nature_score' => 0,
                'family_score' => 0,
                'romantic_score' => 0,
                'culture_score' => 0,
                'food_score' => 0,
                'shopping_score' => 0,
                'photography_score' => 0,
                'adventure_score' => 0,
                'crowdedness_score' => 0,
            ])->create([
                'google_rating' => 1.0,
                'popularity_score' => 10,
                'category' => 'Historical',
            ]);

            $qualityPlace = Place::factory()->withScores([
                'history_score' => 10,
                'nature_score' => 90,
                'family_score' => 90,
                'romantic_score' => 90,
                'culture_score' => 90,
                'food_score' => 90,
                'shopping_score' => 90,
                'photography_score' => 90,
                'adventure_score' => 90,
                'crowdedness_score' => 90,
            ])->create([
                'google_rating' => 1.0,
                'popularity_score' => 10,
                'category' => 'Nature',
            ]);

            UserInteraction::create([
                'user_id' => $user->id,
                'place_id' => $behaviorPlace->id,
                'interaction_type' => 'place_view',
                'action' => 'view',
                'weight' => 1,
                'metadata' => [],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $engine = app(RecommendationScoringEngine::class);

            $behaviorResult = $engine->recommend($user, [], 'behavior_only');
            $qualityResult = $engine->recommend($user, [], 'quality_only');

            $this->assertEquals($behaviorPlace->id, $behaviorResult['items']->first()['place']->id);
            $this->assertEquals($qualityPlace->id, $qualityResult['items']->first()['place']->id);
            $this->assertNotSame(
                $behaviorResult['items']->first()['final_score'],
                $qualityResult['items']->first()['final_score']
            );
        } finally {
            Config::set('recommendations', $original);
        }
    }

    public function test_inspiration_context_triggers_semantic_candidate_boosting(): void
    {
        $user = User::factory()->create();

        $nature = Place::factory()->withScores([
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
        ])->create([
            'category' => 'Nature',
            'google_rating' => 3.5,
            'popularity_score' => 55,
            'budget_tier' => 'medium',
            'status' => 'Approved',
            'safety_status' => 'open',
        ]);

        $historical = Place::factory()->withScores([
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
        ])->create([
            'category' => 'Historical',
            'google_rating' => 3.5,
            'popularity_score' => 55,
            'budget_tier' => 'medium',
            'status' => 'Approved',
            'safety_status' => 'open',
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

        $engine = app(RecommendationScoringEngine::class);
        $result = $engine->recommend($user, [
            'inspiration_text' => 'I want green mountains, photography, and a medium budget trip away from work pressure',
            'inspiration' => [
                'travel_motivation' => 'relaxation',
                'environment_preference' => 'green mountains',
                'weather_preference' => 'sunny and warm',
                'exploration_level' => 'hidden gems',
                'special_interests' => ['photography'],
                'budget_tier' => 'medium',
            ],
        ], 'rule_v1');

        $this->assertTrue($result['inspiration_used']);
        $this->assertNotNull($result['semantic_query']);
        $this->assertStringContainsString('green mountains', $result['semantic_query']);
        $this->assertSame($nature->id, $result['items']->first()['place']->id);
        $this->assertGreaterThan(
            $result['items']->skip(1)->first()['score_breakdown']['semantic_match'],
            $result['items']->first()['score_breakdown']['semantic_match']
        );
        $this->assertSame('medium', $fakeSemanticSearch->lastCall['filters']['budget_tier'] ?? null);
    }
}
