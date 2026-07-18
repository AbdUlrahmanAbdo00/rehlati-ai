<?php

namespace Database\Seeders;

use App\Models\Place;
use App\Models\User;
use App\Models\UserInteraction;
use App\Services\Recommendations\InteractionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class RecommendationDemoSeeder extends Seeder
{
    public function run(): void
    {
        $historyUser = User::firstOrCreate(
            ['email' => 'history_user@example.com'],
            [
                'name' => 'History Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        $natureUser = User::firstOrCreate(
            ['email' => 'nature_user@example.com'],
            [
                'name' => 'Nature Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        $familyUser = User::firstOrCreate(
            ['email' => 'family_user@example.com'],
            [
                'name' => 'Family Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        $photographyUser = User::firstOrCreate(
            ['email' => 'photography_user@example.com'],
            [
                'name' => 'Photography Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        $mixedUser = User::firstOrCreate(
            ['email' => 'mixed_user@example.com'],
            [
                'name' => 'Mixed Interests Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        $coldStartUser = User::firstOrCreate(
            ['email' => 'cold_start_user@example.com'],
            [
                'name' => 'Cold Start Demo User',
                'phone_number' => null,
                'role' => 'User',
                'is_verified' => true,
            ]
        );

        UserInteraction::whereIn('user_id', [
            $historyUser->id,
            $natureUser->id,
            $familyUser->id,
            $photographyUser->id,
            $mixedUser->id,
            $coldStartUser->id,
        ])->delete();

        $interactionService = app(InteractionService::class);

        $historyPlaces = $this->selectPlaces([
            'history_score',
            'culture_score',
            'photography_score',
        ], 5);

        $naturePlaces = $this->selectPlaces([
            'nature_score',
            'photography_score',
            'adventure_score',
        ], 5);

        $familyPlaces = $this->selectPlaces([
            'family_score',
            'food_score',
            'culture_score',
        ], 5);

        $photographyPlaces = $this->selectPlaces([
            'photography_score',
            'nature_score',
            'culture_score',
        ], 5);

        $mixedPlaces = $this->selectPlaces([
            'history_score',
            'nature_score',
            'family_score',
            'culture_score',
            'food_score',
            'photography_score',
            'adventure_score',
        ], 7);

        $this->seedUserInteractions($interactionService, $historyUser, $historyPlaces, [
            'place_view',
            'favorite_add',
            'share',
            'itinerary_add',
            'recommendation_click',
        ]);

        $this->seedUserInteractions($interactionService, $natureUser, $naturePlaces, [
            'place_view',
            'recommendation_click',
            'share',
            'itinerary_add',
            'favorite_add',
        ]);

        $this->seedUserInteractions($interactionService, $familyUser, $familyPlaces, [
            'place_view',
            'favorite_add',
            'itinerary_add',
            'recommendation_click',
            'share',
        ]);

        $this->seedUserInteractions($interactionService, $photographyUser, $photographyPlaces, [
            'recommendation_click',
            'place_view',
            'share',
            'favorite_add',
            'itinerary_add',
        ]);

        $this->seedUserInteractions($interactionService, $mixedUser, $mixedPlaces, [
            'place_view',
            'recommendation_click',
            'favorite_add',
            'share',
            'itinerary_add',
        ]);
    }

    /**
     * @param  array<int, string>  $scoreKeys
     */
    private function selectPlaces(array $scoreKeys, int $limit): Collection
    {
        return Place::query()
            ->where('status', 'Approved')
            ->where('safety_status', 'open')
            ->get()
            ->sortByDesc(function (Place $place) use ($scoreKeys): float {
                $scores = $place->scores ?? [];
                $total = 0.0;

                foreach ($scoreKeys as $key) {
                    $value = $scores[$key] ?? 0;
                    $total += is_numeric($value) ? (float) $value : 0.0;
                }

                $google = is_numeric($place->google_rating ?? null) ? ((float) $place->google_rating * 20) : 0.0;
                $popularity = is_numeric($place->popularity_score ?? null) ? (float) $place->popularity_score : 0.0;

                return $total + ($google * 0.1) + ($popularity * 0.05);
            })
            ->take($limit)
            ->values();
    }

    /**
     * @param  array<int, string>  $interactionTypes
     */
    private function seedUserInteractions(
        InteractionService $interactionService,
        User $user,
        Collection $places,
        array $interactionTypes
    ): void {
        foreach ($places->values() as $index => $place) {
            $type = $interactionTypes[$index % count($interactionTypes)];
            $interactionService->record(
                $user,
                $place,
                $type,
                'recommendations.demo',
                ['scenario' => $user->email]
            );
        }
    }
}
