<?php

namespace Tests\Unit;

use App\Models\Place;
use App\Models\User;
use App\Models\UserPreference;
use App\Services\Recommendations\BehaviorAnalyzer;
use App\Services\Recommendations\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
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

    public function test_interaction_weights_and_version_come_from_config(): void
    {
        Config::set('recommendations.interaction_weights_version', 'interaction_test_v2');
        Config::set('recommendations.interaction_weights.place_view', 7.5);
        $user = User::factory()->create();
        $place = Place::factory()->create();

        $interaction = $this->interactionService->record($user, $place, 'place_view');

        $this->assertSame(7.5, $interaction->weight);
        $this->assertSame('interaction_test_v2', $interaction->weight_version);
    }

    public function test_recent_interactions_have_more_influence_than_old_interactions(): void
    {
        Config::set('recommendations.time_decay.half_life_days', 30);
        $user = User::factory()->create();
        $recentHistory = Place::factory()->withScores([
            'history_score' => 100,
            'nature_score' => 0,
        ])->create();
        $oldNature = Place::factory()->withScores([
            'history_score' => 0,
            'nature_score' => 100,
        ])->create();

        $this->interactionService->record($user, $recentHistory, 'place_view', context: ['occurred_at' => now()]);
        $this->interactionService->record($user, $oldNature, 'place_view', context: ['occurred_at' => now()->subDays(60)]);

        $profile = $this->analyzer->analyze($user->id);

        $this->assertGreaterThan($profile['behavior_profile']['nature'], $profile['behavior_profile']['history']);
        $this->assertSame(2, $profile['effective_interactions_count']);
        $this->assertGreaterThan(0, $profile['confidence']);
        $this->assertSame(30.0, $profile['time_decay']['half_life_days']);
    }

    public function test_analyzer_distinguishes_all_three_user_states(): void
    {
        $pureUser = User::factory()->create();
        $preferenceUser = User::factory()->create();
        UserPreference::create(['user_id' => $preferenceUser->id]);
        $behavioralUser = User::factory()->create();
        $place = Place::factory()->create();
        $this->interactionService->record($behavioralUser, $place, 'place_click');

        $this->assertSame('pure_cold_start', $this->analyzer->analyze($pureUser->id)['user_state']);
        $this->assertSame('preference_cold_start', $this->analyzer->analyze($preferenceUser->id)['user_state']);
        $this->assertSame('behavioral_user', $this->analyzer->analyze($behavioralUser->id)['user_state']);
    }

    public function test_expired_interactions_are_counted_but_do_not_affect_profile(): void
    {
        Config::set('recommendations.time_decay.max_age_days', 30);
        $user = User::factory()->create();
        $place = Place::factory()->withScores(['history_score' => 100])->create();
        $this->interactionService->record($user, $place, 'favorite_add', context: [
            'occurred_at' => now()->subDays(31),
        ]);

        $profile = $this->analyzer->analyze($user->id);

        $this->assertSame(1, $profile['interactions_count']);
        $this->assertSame(0, $profile['effective_interactions_count']);
        $this->assertSame(1, $profile['signal_summary']['expired']);
        $this->assertSame('pure_cold_start', $profile['user_state']);
        $this->assertSame(0.0, $profile['behavior_profile']['history']);
    }

    public function test_removal_is_neutral_but_explicit_rejection_is_negative(): void
    {
        $neutralUser = User::factory()->create();
        $negativeUser = User::factory()->create();
        $place = Place::factory()->withScores(['history_score' => 100])->create();

        $this->interactionService->record($neutralUser, $place, 'favorite_add');
        $this->interactionService->record($neutralUser, $place, 'favorite_remove');
        $this->interactionService->record($negativeUser, $place, 'not_interested');

        $neutral = $this->analyzer->analyze($neutralUser->id);
        $negative = $this->analyzer->analyze($negativeUser->id);

        $this->assertGreaterThan(0, $neutral['behavior_profile']['history']);
        $this->assertSame(1, $neutral['signal_summary']['neutral']);
        $this->assertLessThan(0, $negative['behavior_profile']['history']);
        $this->assertSame(1, $negative['signal_summary']['negative']);
    }
}
