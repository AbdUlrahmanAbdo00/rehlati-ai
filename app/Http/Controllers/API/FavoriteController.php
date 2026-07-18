<?php

namespace App\Http\Controllers\API;

use App\Enums\RecommendationInteractionType;
use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\UserInteraction;
use App\Services\Recommendations\InteractionService;
use App\Services\Recommendations\RecommendationTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(name="Favorites", description="Favorite state backed by append-only behavior events")
 */
class FavoriteController extends Controller
{
    public function __construct(
        private readonly InteractionService $interactionService,
        private readonly RecommendationTrackingService $trackingService,
    ) {}

    /**
     * @OA\Get(
     *     path="/favorites", tags={"Favorites"}, summary="List current favorites",
     *     description="Uses the latest favorite_add/favorite_remove state for each place.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Response(response=200, description="Current favorite places"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        $favoritePlaceIds = UserInteraction::query()
            ->where('user_id', auth('api')->id())
            ->whereNotNull('place_id')
            ->where(function ($query): void {
                $query->whereIn('interaction_type', [
                    RecommendationInteractionType::FavoriteAdd->value,
                    RecommendationInteractionType::FavoriteRemove->value,
                ])->orWhere(function ($legacy): void {
                    $legacy->whereNull('interaction_type')->whereIn('action', ['save', 'remove']);
                });
            })
            ->orderBy('id')
            ->get()
            ->groupBy('place_id')
            ->filter(function ($events): bool {
                $latest = $events->last();

                return $latest->interaction_type === RecommendationInteractionType::FavoriteAdd->value
                    || ($latest->interaction_type === null && $latest->action === 'save');
            })
            ->keys();

        $places = Place::query()->whereIn('id', $favoritePlaceIds)->with('images')->get();

        return response()->json([
            'success' => true,
            'data' => $places,
        ]);
    }

    /**
     * @OA\Post(
     *     path="/favorites/{placeId}", tags={"Favorites"}, summary="Add a favorite",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="placeId", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="X-Recommendation-Request-UUID", in="header", required=false,
     *         description="Supply with X-Recommendation-Result-UUID when saving from recommendations",
     *
     *         @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Parameter(name="X-Recommendation-Result-UUID", in="header", required=false,
     *         description="Supply with X-Recommendation-Request-UUID when saving from recommendations",
     *
     *         @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(response=200, description="Favorite added idempotently")
     * )
     */
    public function store(Request $request, int $placeId): JsonResponse
    {
        $place = Place::findOrFail($placeId);
        $user = auth('api')->user();

        if (! $this->isFavorite($user->id, $placeId)) {
            $attribution = $this->trackingService->attributionContext(
                $user,
                $place,
                $request->header('X-Recommendation-Request-UUID'),
                $request->header('X-Recommendation-Result-UUID')
            );
            $this->interactionService->record(
                $user,
                $place,
                RecommendationInteractionType::FavoriteAdd->value,
                'favorites.store',
                [],
                $attribution
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Added to favorites.',
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/favorites/{placeId}", tags={"Favorites"}, summary="Remove a favorite",
     *     description="Records a neutral favorite_remove event and preserves behavior history.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="placeId", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Favorite removed idempotently")
     * )
     */
    public function destroy(int $placeId): JsonResponse
    {
        $place = Place::findOrFail($placeId);
        $user = auth('api')->user();

        if ($this->isFavorite($user->id, $placeId)) {
            $this->interactionService->record(
                $user,
                $place,
                RecommendationInteractionType::FavoriteRemove->value,
                'favorites.destroy'
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Removed from favorites.',
        ]);
    }

    private function isFavorite(int $userId, int $placeId): bool
    {
        $latest = UserInteraction::query()
            ->where('user_id', $userId)
            ->where('place_id', $placeId)
            ->where(function ($query): void {
                $query->whereIn('interaction_type', [
                    RecommendationInteractionType::FavoriteAdd->value,
                    RecommendationInteractionType::FavoriteRemove->value,
                ])->orWhere(function ($legacy): void {
                    $legacy->whereNull('interaction_type')->whereIn('action', ['save', 'remove']);
                });
            })
            ->latest('id')
            ->first();

        return $latest?->interaction_type === RecommendationInteractionType::FavoriteAdd->value
            || ($latest?->interaction_type === null && $latest?->action === 'save');
    }
}
