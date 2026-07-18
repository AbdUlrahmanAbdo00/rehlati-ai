<?php

namespace Tests\Unit;

use App\Models\Place;
use App\Models\User;
use App\Services\Recommendations\BehaviorAnalyzer;
use App\Services\Recommendations\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BehaviorAnalyzerTest extends TestCase
{
    use RefreshDatabase;

    private BehaviorAnalyzer $analyzer;
    private InteractionService $interactionService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->analyzer = app(BehaviorAnalyzer::class);
        $this->interactionService = app(InteractionService::class);
    }

    public function test_behavior_profile_scores_are_based_on_interaction_weight_and_place_scores(): void
    {
        $user = User::factory()->create();
        $historyPlace = Place::factory()->withScores([
            'history_score' => 90,
            'nature_score' => 10,
        ])->create();
        $naturePlace = Place::factory()->withScores([
            'history_score' => 10,
            'nature_score' => 80,
        ])->create();

        $this->interactionService->record($user, $historyPlace, 'place_view');
        $this->interactionService->record($user, $naturePlace, 'recommendation_click');

        $profile = $this->analyzer->analyze($user->id);

        $this->assertSame($user->id, $profile['user_id']);
        $this->assertEquals(2, $profile['interactions_count']);
        $this->assertGreaterThan($profile['behavior_profile']['history'], $profile['behavior_profile']['nature']);
        $this->assertSame('nature', $profile['top_interests'][0]);
    }

    public function test_negative_interactions_reduce_score(): void
    {
        $user = User::factory()->create();
        $positivePlace = Place::factory()->withScores([
            'history_score' => 0,
            'nature_score' => 90,
        ])->create();
        $negativePlace = Place::factory()->withScores([
            'history_score' => 80,
            'nature_score' => 10,
        ])->create();

        $this->interactionService->record($user, $positivePlace, 'place_click');
        $this->interactionService->record($user, $negativePlace, 'recommendation_skip');

        $profile = $this->analyzer->analyze($user->id);

        $this->assertLessThan(0, $profile['behavior_profile']['history']);
    }
}
