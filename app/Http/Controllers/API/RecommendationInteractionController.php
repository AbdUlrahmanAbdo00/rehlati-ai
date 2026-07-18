<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecommendationInteractionRequest;
use App\Models\Place;
use App\Services\Recommendations\BehaviorAnalyzer;
use App\Services\Recommendations\InteractionService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Recommendation Tracking",
 *     description="Record user behavior for recommendation analysis"
 * )
 */
class RecommendationInteractionController extends Controller
{
    public function __construct(
        private readonly InteractionService $interactionService,
        private readonly BehaviorAnalyzer $behaviorAnalyzer
    ) {
    }

    /**
     * @OA\Post(
     *     path="/recommendation/interactions",
     *     tags={"Recommendation Tracking"},
     *     summary="Record a recommendation interaction",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"interaction_type"},
     *             @OA\Property(property="place_id", type="integer", nullable=true, example=42),
     *             @OA\Property(property="interaction_type", type="string",
     *                 enum={"place_view","place_click","recommendation_view","recommendation_click","recommendation_skip","search","share","itinerary_add","favorite_add","favorite_remove","review_create","rating_create"},
     *                 example="place_view"),
     *             @OA\Property(property="source", type="string", nullable=true, example="places.show"),
     *             @OA\Property(property="metadata", type="object", nullable=true)
     *         )
     *     ),
     *     @OA\Response(response=201, description="Interaction recorded"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(StoreRecommendationInteractionRequest $request): JsonResponse
    {
        $user = auth('api')->user();
        $place = $request->filled('place_id')
            ? Place::find($request->integer('place_id'))
            : null;

        $interaction = $this->interactionService->record(
            $user,
            $place,
            $request->string('interaction_type')->toString(),
            $request->input('source'),
            $request->input('metadata', [])
        );

        return response()->json([
            'message' => 'Interaction recorded.',
            'data' => [
                'id' => $interaction->id,
                'user_id' => $interaction->user_id,
                'place_id' => $interaction->place_id,
                'interaction_type' => $interaction->interaction_type,
                'source' => $interaction->source,
                'weight' => $interaction->weight,
                'metadata' => $interaction->metadata,
                'created_at' => $interaction->created_at,
            ],
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/recommendation/behavior-profile",
     *     tags={"Recommendation Tracking"},
     *     summary="Get the current user's behavior profile",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Behavior profile",
     *         @OA\JsonContent(
     *             @OA\Property(property="user_id", type="integer", example=7),
     *             @OA\Property(property="behavior_profile", type="object"),
     *             @OA\Property(property="top_interests", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="interactions_count", type="integer", example=20)
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function behaviorProfile(): JsonResponse
    {
        $user = auth('api')->user();

        return response()->json($this->behaviorAnalyzer->analyze($user->id));
    }
}
