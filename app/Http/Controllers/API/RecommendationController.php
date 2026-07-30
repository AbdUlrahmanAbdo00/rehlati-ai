<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Services\Recommendations\RecommendationScoringEngine;
use App\Services\Recommendations\RecommendationTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Recommendations",
 *     description="AI-powered place recommendations based on user behavior and place quality"
 * )
 */
class RecommendationController extends Controller
{
    public function __construct(
        private readonly RecommendationScoringEngine $engine,
        private readonly RecommendationTrackingService $trackingService,
    ) {}

    /**
     * @OA\Get(
     *     path="/recommendations",
     *     tags={"Recommendations"},
     *     summary="Get ranked place recommendations",
     *     description="Ranks approved and open places using the selected recommendation algorithm.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="algorithm", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="rule_v1")),
     *
     *     @OA\Parameter(name="inspiration_text", in="query", required=false,
     *         description="Free-form inspiration text coming from the chat layer or user prompt",
     *
     *         @OA\Schema(type="string", example="I want green mountains, photography, and a medium budget")),
     *
     *     @OA\Parameter(name="inspiration", in="query", required=false,
     *         description="Structured inspiration context used to build semantic retrieval text",
     *
     *         @OA\Schema(type="object",
     *             @OA\Property(property="travel_motivation", type="string", example="relaxation"),
     *             @OA\Property(property="environment_preference", type="string", example="green mountains"),
     *             @OA\Property(property="weather_preference", type="string", example="winter and snow"),
     *             @OA\Property(property="exploration_level", type="string", example="hidden gems"),
     *             @OA\Property(property="special_interests", type="array", @OA\Items(type="string", example="photography")),
     *             @OA\Property(property="budget_tier", type="string", enum={"free","low","medium","high"}, example="medium"),
     *             @OA\Property(property="query_text", type="string", example="I want a scenic trip away from work pressure")
     *         )),
     *
     *     @OA\Parameter(name="X-Request-UUID", in="header", required=false,
     *         description="Optional correlation UUID; Laravel generates one when omitted",
     *
     *         @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Parameter(name="city", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="Damascus")),
     *
     *     @OA\Parameter(name="governorate", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="Damascus")),
     *
     *     @OA\Parameter(name="category", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="Historical")),
     *
     *     @OA\Parameter(name="budget_tier", in="query", required=false,
     *
     *         @OA\Schema(type="string", enum={"free","low","medium","high"}, example="medium")),
     *
     *     @OA\Parameter(name="limit", in="query", required=false,
     *
     *         @OA\Schema(type="integer", minimum=1, maximum=50, default=20, example=10)),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Ranked recommendation list",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="request_uuid", type="string", format="uuid"),
     *             @OA\Property(property="algorithm_version", type="string", example="rule_v1"),
     *             @OA\Property(property="algorithm_name", type="string", nullable=true, example="Balanced Rule-Based Ranking"),
     *             @OA\Property(property="interaction_weights_version", type="string", example="interaction_v1"),
     *             @OA\Property(property="user_state", type="string", enum={"pure_cold_start","preference_cold_start","behavioral_user"}),
     *             @OA\Property(property="profile_confidence", type="number", format="float", example=0.72),
     *             @OA\Property(property="inspiration_used", type="boolean", example=true),
     *             @OA\Property(property="semantic_query", type="string", nullable=true, example="دافع السفر: relaxation. تفضيل البيئة: green mountains. ..."),
     *             @OA\Property(property="semantic_candidate_count", type="integer", example=12),
     *             @OA\Property(property="fallback_used", type="boolean", example=false),
     *             @OA\Property(property="data", type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="result_uuid", type="string", format="uuid"),
     *                     @OA\Property(property="final_score", type="number", format="float", example=0.7812),
     *                     @OA\Property(property="raw_score", type="number", format="float", example=0.7412),
     *                     @OA\Property(property="raw_rank", type="integer", example=2),
     *                     @OA\Property(property="final_rank", type="integer", example=1),
     *                     @OA\Property(property="reason_codes", type="array", @OA\Items(type="string", example="matches_behavior_history")),
     *                     @OA\Property(property="score", type="number", format="float", example=0.7812, description="Backward-compatible alias for final_score"),
     *                     @OA\Property(property="score_breakdown", type="object",
     *                         @OA\Property(property="behavior_match", type="number", format="float", example=0.82),
     *                         @OA\Property(property="preference_match", type="number", format="float", example=0.70),
     *                         @OA\Property(property="personalization_match", type="number", format="float", example=0.79),
     *                         @OA\Property(property="place_quality", type="number", format="float", example=0.74),
     *                         @OA\Property(property="popularity", type="number", format="float", example=0.66),
     *                         @OA\Property(property="google_rating", type="number", format="float", example=0.86, description="Backward-compatible key containing the normalized combined Google + local rating"),
     *                         @OA\Property(property="semantic_match", type="number", format="float", example=0.91),
     *                         @OA\Property(property="semantic_weight", type="number", format="float", example=0.25),
     *                         @OA\Property(property="semantic_boost", type="number", format="float", example=0.23),
     *                         @OA\Property(property="diversity_bonus", type="number", format="float", example=0.40)
     *                     ),
     *                     @OA\Property(property="place", type="object", description="PlaceResource object")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="total", type="integer", example=10),
     *                 @OA\Property(property="limit", type="integer", example=10),
     *                 @OA\Property(property="candidate_count", type="integer", example=150),
     *                 @OA\Property(property="duration_ms", type="integer", example=37),
     *                 @OA\Property(property="city", type="string", nullable=true, example="Damascus"),
     *                 @OA\Property(property="governorate", type="string", nullable=true, example="Damascus"),
     *                 @OA\Property(property="category", type="string", nullable=true, example="Historical"),
     *                 @OA\Property(property="budget_tier", type="string", nullable=true, example="medium")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $request->merge([
            'request_uuid' => $request->input('request_uuid') ?? $request->header('X-Request-UUID'),
        ]);
        $algorithmKeys = array_keys((array) config('recommendations.algorithms', []));

        $params = $request->validate([
            'algorithm' => ['sometimes', 'string', Rule::in($algorithmKeys)],
            'request_uuid' => ['sometimes', 'nullable', 'uuid'],
            'city' => ['sometimes', 'string', 'max:100'],
            'governorate' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:100'],
            'budget_tier' => ['sometimes', 'in:free,low,medium,high'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'group_type' => ['sometimes', 'in:solo,couple,friends,family'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'numeric', 'min:1', 'max:500'],
            'inspiration_text' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'inspiration' => ['sometimes', 'array'],
            'inspiration.travel_motivation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'inspiration.environment_preference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'inspiration.weather_preference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'inspiration.exploration_level' => ['sometimes', 'nullable', 'string', 'max:255'],
            'inspiration.special_interests' => ['sometimes', 'array'],
            'inspiration.special_interests.*' => ['string', 'max:100'],
            'inspiration.budget_tier' => ['sometimes', 'nullable', 'in:free,low,medium,high'],
            'inspiration.query_text' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        $algorithm = $params['algorithm'] ?? null;
        $limit = (int) ($params['limit'] ?? 20);
        $result = $this->trackingService->generate(
            auth('api')->user(),
            collect($params)->except('request_uuid')->all(),
            $algorithm,
            $params['request_uuid'] ?? null,
            $limit,
            [
                'source' => $request->header('X-Client-Source'),
                'locale' => $request->header('Accept-Language'),
                'downstream_request_uuid' => $params['request_uuid'] ?? null,
            ]
        );

        return response()->json([
            'request_uuid' => $result['request_uuid'],
            'algorithm_version' => $result['algorithm_version'],
            'algorithm_name' => $result['algorithm_name'],
            'interaction_weights_version' => $result['interaction_weights_version'],
            'user_state' => $result['user_state'],
            'profile_confidence' => $result['profile_confidence'],
            'fallback_used' => $result['fallback_used'],
            'data' => $result['items']->take($limit)->map(fn (array $item) => [
                'result_uuid' => $item['result_uuid'],
                'raw_score' => $item['raw_score'],
                'final_score' => $item['final_score'],
                'score' => $item['score'],
                'raw_rank' => $item['raw_rank'],
                'final_rank' => $item['final_rank'],
                'reason_codes' => $item['reason_codes'],
                'score_breakdown' => $item['score_breakdown'],
                'place' => new PlaceResource($item['place']),
            ])->values(),
            'inspiration_used' => $result['inspiration_used'],
            'semantic_query' => $result['semantic_query'],
            'semantic_candidate_count' => $result['semantic_candidate_count'],
            'meta' => [
                'total' => $result['items']->take($limit)->count(),
                'limit' => $limit,
                'candidate_count' => $result['candidate_count'],
                'duration_ms' => $result['duration_ms'],
                'city' => $params['city'] ?? null,
                'governorate' => $params['governorate'] ?? null,
                'category' => $params['category'] ?? null,
                'budget_tier' => $params['budget_tier'] ?? null,
            ],
        ])->header('X-Request-UUID', $result['request_uuid']);
    }

    /**
     * @OA\Get(
     *     path="/recommendations/algorithms",
     *     tags={"Recommendations"},
     *     summary="List available recommendation algorithms",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Available algorithms",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="default_algorithm", type="string", example="rule_v1"),
     *             @OA\Property(property="interaction_weights_version", type="string", example="interaction_v1"),
     *             @OA\Property(property="algorithms", type="array",
     *
     *                 @OA\Items(
     *
     *                     @OA\Property(property="key", type="string", example="rule_v1"),
     *                     @OA\Property(property="name", type="string", example="Balanced Rule-Based Ranking"),
     *                     @OA\Property(property="description", type="string", example="Balanced ranking using behavior, quality, popularity, rating, and diversity."),
     *                     @OA\Property(property="weights", type="object")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function algorithms(): JsonResponse
    {
        return response()->json([
            'default_algorithm' => config('recommendations.default_algorithm'),
            'interaction_weights_version' => config('recommendations.interaction_weights_version'),
            'algorithms' => $this->engine->availableAlgorithms(),
        ]);
    }

    /**
     * @OA\Get(
     *     path="/recommendations/metrics",
     *     tags={"Recommendations"},
     *     summary="Get the authenticated user's recommendation funnel metrics",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Response(response=200, description="Requests, impressions, clicks, conversions, CTR, and conversion rate")
     * )
     */
    public function metrics(): JsonResponse
    {
        return response()->json([
            'data' => $this->trackingService->metrics(auth('api')->user()),
        ]);
    }
}
