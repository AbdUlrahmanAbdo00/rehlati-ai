<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecommendationInteractionRequest;
use App\Models\Place;
use App\Services\Recommendations\BehaviorAnalyzer;
use App\Services\Recommendations\InteractionService;
use App\Services\Recommendations\RecommendationTrackingService;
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
        private readonly BehaviorAnalyzer $behaviorAnalyzer,
        private readonly RecommendationTrackingService $trackingService,
    ) {}

    /**
     * @OA\Post(
     *     path="/recommendation/interactions",
     *     tags={"Recommendation Tracking"},
     *     summary="Record a recommendation interaction",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"interaction_type","event_uuid"},
     *
     *             @OA\Property(property="place_id", type="integer", nullable=true, example=42),
     *             @OA\Property(property="interaction_type", type="string",
     *                 enum={"place_view","place_click","recommendation_view","recommendation_click","recommendation_skip","search","share","itinerary_add","itinerary_remove","favorite_add","favorite_remove","review_create","rating_create","not_interested"},
     *                 example="place_view"),
     *             @OA\Property(property="source", type="string", nullable=true, example="places.show"),
     *             @OA\Property(property="metadata", type="object", nullable=true),
     *             @OA\Property(property="event_uuid", type="string", format="uuid", description="Required idempotency key; reuse the same UUID when retrying the same event"),
     *             @OA\Property(property="request_uuid", type="string", format="uuid", nullable=true),
     *             @OA\Property(property="result_uuid", type="string", format="uuid", nullable=true),
     *             @OA\Property(property="duration_ms", type="integer", nullable=true),
     *             @OA\Property(property="occurred_at", type="string", format="date-time", nullable=true),
     *             @OA\Property(property="session_id", type="string", nullable=true)
     *         )
     *     ),
     *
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
        $attribution = $this->trackingService->attributionContext(
            $user,
            $place,
            $request->input('request_uuid'),
            $request->input('result_uuid')
        );

        $interaction = $this->interactionService->record(
            $user,
            $place,
            $request->string('interaction_type')->toString(),
            $request->input('source'),
            $request->input('metadata', []),
            [
                ...$request->only(['event_uuid', 'duration_ms', 'occurred_at', 'session_id']),
                ...$attribution,
            ]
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
                'weight_version' => $interaction->weight_version,
                'request_uuid' => $interaction->recommendationRequest?->request_uuid,
                'result_uuid' => $interaction->recommendationResult?->result_uuid,
                'metadata' => $interaction->metadata,
                'event_uuid' => $interaction->event_uuid,
                'duration_ms' => $interaction->duration_ms,
                'occurred_at' => $interaction->occurred_at,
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
     *
     *     @OA\Response(
     *         response=200,
     *         description="Behavior profile",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="user_id", type="integer", example=7),
     *             @OA\Property(property="behavior_profile", type="object"),
     *             @OA\Property(property="profile_dimensions", type="object"),
     *             @OA\Property(property="preference_profile", type="object"),
     *             @OA\Property(property="top_interests", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="interactions_count", type="integer", example=20),
     *             @OA\Property(property="effective_interactions_count", type="integer", example=12),
     *             @OA\Property(property="confidence", type="number", format="float", example=0.72),
     *             @OA\Property(property="user_state", type="string", enum={"pure_cold_start","preference_cold_start","behavioral_user"}),
     *             @OA\Property(property="signal_summary", type="object"),
     *             @OA\Property(property="interaction_weights_version", type="string", example="interaction_v1"),
     *             @OA\Property(property="weight_versions", type="object"),
     *             @OA\Property(property="time_decay", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function behaviorProfile(): JsonResponse
    {
        $user = auth('api')->user();

        return response()->json($this->behaviorAnalyzer->analyze($user->id));
    }
}
