<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Models\User;
use App\Services\Recommendations\BehaviorAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class RecommendationDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_command_creates_three_users_with_distinct_profiles(): void
    {
        $this->seedDemoPlaces();

        Artisan::call('recommendations:seed-demo');

        $historyUser = User::where('email', 'history_user@example.com')->firstOrFail();
        $natureUser = User::where('email', 'nature_user@example.com')->firstOrFail();
        $coldStartUser = User::where('email', 'cold_start_user@example.com')->firstOrFail();

        $this->assertSame(3, User::whereIn('email', [
            'history_user@example.com',
            'nature_user@example.com',
            'cold_start_user@example.com',
        ])->count());

        $historyProfile = app(BehaviorAnalyzer::class)->analyze($historyUser->id);
        $natureProfile = app(BehaviorAnalyzer::class)->analyze($natureUser->id);
        $coldStartProfile = app(BehaviorAnalyzer::class)->analyze($coldStartUser->id);

        $this->assertGreaterThan(
            $natureProfile['behavior_profile']['history'],
            $historyProfile['behavior_profile']['history']
        );
        $this->assertGreaterThan(
            $historyProfile['behavior_profile']['nature'],
            $natureProfile['behavior_profile']['nature']
        );
        $this->assertSame(0, $coldStartProfile['interactions_count']);
        $this->assertTrue(collect($coldStartProfile['behavior_profile'])->every(fn ($value) => (float) $value === 0.0));
    }

    private function seedDemoPlaces(): void
    {
        Place::factory()->count(5)->create([
            'status' => 'Approved',
            'safety_status' => 'open',
            'category' => 'Historical',
            'scores' => [
                'history_score' => 95,
                'nature_score' => 10,
                'family_score' => 20,
                'romantic_score' => 10,
                'culture_score' => 90,
                'food_score' => 15,
                'shopping_score' => 15,
                'photography_score' => 25,
                'adventure_score' => 10,
                'crowdedness_score' => 35,
            ],
        ]);

        Place::factory()->count(5)->create([
            'status' => 'Approved',
            'safety_status' => 'open',
            'category' => 'Nature',
            'scores' => [
                'history_score' => 10,
                'nature_score' => 95,
                'family_score' => 20,
                'romantic_score' => 10,
                'culture_score' => 15,
                'food_score' => 10,
                'shopping_score' => 10,
                'photography_score' => 90,
                'adventure_score' => 88,
                'crowdedness_score' => 15,
            ],
        ]);
    }
}
