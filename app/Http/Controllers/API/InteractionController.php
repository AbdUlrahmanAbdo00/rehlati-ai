<?php

namespace App\Http\Controllers\API;

use App\Enums\RecommendationInteractionType;
use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Services\Recommendations\InteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Interactions",
 *     description="Track user behavior — feeds the recommendation engine's implicit learning"
 * )
 */
class InteractionController extends Controller
{
    public function __construct(private readonly InteractionService $interactionService) {}

    /**
     * @OA\Post(
     *     path="/interactions",
     *     tags={"Interactions"},
     *     summary="Record a user interaction with a place",
     *     description="Logs a behavioral signal. The recommender blends these into the user's taste vector: view=1 (×2 if >30s), save=3, share=4, select=5, skip=−1, remove=−3, with a 30-day half-life decay over a 90-day window.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"place_id","action"},
     *
     *             @OA\Property(property="place_id", type="integer", example=42),
     *             @OA\Property(property="action", type="string",
     *                 enum={"view","save","skip","select","remove","share"}, example="save"),
     *             @OA\Property(property="duration_seconds", type="integer", nullable=true, example=75,
     *                 description="For view actions — seconds spent on the place page")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Interaction recorded",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Interaction recorded."),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="place_id", type="integer", example=42),
     *                 @OA\Property(property="action", type="string", example="save")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'place_id' => ['required', 'integer', 'exists:places,id'],
            'action' => ['required', 'in:view,save,skip,select,remove,share'],
            'duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'event_uuid' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $type = match ($data['action']) {
            'view' => RecommendationInteractionType::PlaceView->value,
            'save' => RecommendationInteractionType::FavoriteAdd->value,
            'skip' => RecommendationInteractionType::RecommendationSkip->value,
            'select' => RecommendationInteractionType::PlaceClick->value,
            'remove' => RecommendationInteractionType::FavoriteRemove->value,
            'share' => RecommendationInteractionType::Share->value,
        };

        $interaction = $this->interactionService->record(
            auth('api')->user(),
            Place::findOrFail($data['place_id']),
            $type,
            'interactions.legacy',
            ['legacy_action' => $data['action']],
            array_filter([
                'event_uuid' => $request->input('event_uuid'),
                'duration_seconds' => $data['duration_seconds'] ?? null,
                'duration_ms' => isset($data['duration_seconds']) ? $data['duration_seconds'] * 1000 : null,
                'session_id' => $request->header('X-Session-Id'),
            ], static fn ($value): bool => $value !== null)
        );

        return response()->json([
            'message' => 'Interaction recorded.',
            'data' => [
                'id' => $interaction->id,
                'place_id' => $interaction->place_id,
                'action' => $interaction->action,
                'event_uuid' => $interaction->event_uuid,
                'weight_version' => $interaction->weight_version,
            ],
        ], 201);
    }
}
