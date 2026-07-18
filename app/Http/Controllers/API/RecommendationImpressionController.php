<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecommendationImpressionsRequest;
use App\Services\Recommendations\RecommendationTrackingService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

class RecommendationImpressionController extends Controller
{
    public function __construct(private readonly RecommendationTrackingService $trackingService) {}

    /**
     * @OA\Post(
     *     path="/recommendations/impressions",
     *     tags={"Recommendations"},
     *     summary="Record recommendation items that became visible",
     *     description="Send only after items are actually visible. Both the batch and each item require unique event UUIDs for idempotency.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"request_uuid","event_uuid","impressions"},
     *
     *         @OA\Property(property="request_uuid", type="string", format="uuid"),
     *         @OA\Property(property="event_uuid", type="string", format="uuid", description="Batch idempotency key"),
     *         @OA\Property(property="source", type="string", example="recommendations.list"),
     *         @OA\Property(property="visible_at", type="string", format="date-time"),
     *         @OA\Property(property="impressions", type="array", @OA\Items(
     *             required={"result_uuid","event_uuid"},
     *             @OA\Property(property="result_uuid", type="string", format="uuid"),
     *             @OA\Property(property="event_uuid", type="string", format="uuid"),
     *             @OA\Property(property="position", type="integer", example=1),
     *             @OA\Property(property="duration_ms", type="integer", example=2500)
     *         ))
     *     )),
     *
     *     @OA\Response(response=201, description="Impressions recorded"),
     *     @OA\Response(response=200, description="Idempotent batch replay"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation or ownership error")
     * )
     */
    public function store(StoreRecommendationImpressionsRequest $request): JsonResponse
    {
        $result = $this->trackingService->recordImpressions(
            auth('api')->user(),
            $request->validated()
        );
        $batch = $result['batch'];

        return response()->json([
            'data' => [
                'batch_event_uuid' => $batch->event_uuid,
                'request_uuid' => $batch->recommendationRequest->request_uuid,
                'impressions_count' => $batch->impressions_count,
                'idempotent_replay' => $result['idempotent_replay'],
            ],
        ], $result['idempotent_replay'] ? 200 : 201);
    }
}
