<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Services\Recommendations\RecommendationScoringEngine;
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
    public function __construct(private readonly RecommendationScoringEngine $engine)
    {
    }

    /**
     * @OA\Get(
     *     path="/recommendations",
     *     tags={"Recommendations"},
     *     summary="Get ranked place recommendations",
     *     description="Ranks approved and open places using the selected recommendation algorithm.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="algorithm", in="query", required=false,
     *         @OA\Schema(type="string", example="rule_v1")),
     *     @OA\Parameter(name="city", in="query", required=false,
     *         @OA\Schema(type="string", example="Damascus")),
     *     @OA\Parameter(name="governorate", in="query", required=false,
     *         @OA\Schema(type="string", example="Damascus")),
     *     @OA\Parameter(name="category", in="query", required=false,
     *         @OA\Schema(type="string", example="Historical")),
     *     @OA\Parameter(name="budget_tier", in="query", required=false,
     *         @OA\Schema(type="string", enum={"free","low","medium","high"}, example="medium")),
     *     @OA\Parameter(name="limit", in="query", required=false,
     *         @OA\Schema(type="integer", minimum=1, maximum=50, default=20, example=10)),
     *     @OA\Response(
     *         response=200,
     *         description="Ranked recommendation list",
     *         @OA\JsonContent(
     *             @OA\Property(property="algorithm_version", type="string", example="rule_v1"),
     *             @OA\Property(property="algorithm_name", type="string", nullable=true, example="Balanced Rule-Based Ranking"),
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="final_score", type="number", format="float", example=0.7812),
     *                     @OA\Property(property="score", type="number", format="float", example=0.7812, description="Backward-compatible alias for final_score"),
     *                     @OA\Property(property="score_breakdown", type="object",
     *                         @OA\Property(property="behavior_match", type="number", format="float", example=0.82),
     *                         @OA\Property(property="place_quality", type="number", format="float", example=0.74),
     *                         @OA\Property(property="popularity", type="number", format="float", example=0.66),
     *                         @OA\Property(property="google_rating", type="number", format="float", example=0.86),
     *                         @OA\Property(property="diversity_bonus", type="number", format="float", example=0.40)
     *                     ),
     *                     @OA\Property(property="place", type="object", description="PlaceResource object")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="total", type="integer", example=10),
     *                 @OA\Property(property="limit", type="integer", example=10),
     *                 @OA\Property(property="city", type="string", nullable=true, example="Damascus"),
     *                 @OA\Property(property="governorate", type="string", nullable=true, example="Damascus"),
     *                 @OA\Property(property="category", type="string", nullable=true, example="Historical"),
     *                 @OA\Property(property="budget_tier", type="string", nullable=true, example="medium")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $algorithmKeys = array_keys((array) config('recommendations.algorithms', []));

        $params = $request->validate([
            'algorithm' => ['sometimes', 'string', Rule::in($algorithmKeys)],
            'city' => ['sometimes', 'string', 'max:100'],
            'governorate' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:100'],
            'budget_tier' => ['sometimes', 'in:free,low,medium,high'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'group_type' => ['sometimes', 'in:solo,couple,friends,family'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'numeric', 'min:1', 'max:500'],
        ]);

        $algorithm = $params['algorithm'] ?? null;
        $result = $this->engine->recommend(auth('api')->user(), $params, $algorithm);
        $limit = (int) ($params['limit'] ?? 20);

        return response()->json([
            'algorithm_version' => $result['algorithm_version'],
            'algorithm_name' => $result['algorithm_name'],
            'data' => $result['items']->take($limit)->map(fn (array $item) => [
                'final_score' => $item['final_score'],
                'score' => $item['score'],
                'score_breakdown' => $item['score_breakdown'],
                'place' => new PlaceResource($item['place']),
            ])->values(),
            'meta' => [
                'total' => $result['items']->take($limit)->count(),
                'limit' => $limit,
                'city' => $params['city'] ?? null,
                'governorate' => $params['governorate'] ?? null,
                'category' => $params['category'] ?? null,
                'budget_tier' => $params['budget_tier'] ?? null,
            ],
        ]);
    }

    /**
     * @OA\Get(
     *     path="/recommendations/algorithms",
     *     tags={"Recommendations"},
     *     summary="List available recommendation algorithms",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Available algorithms",
     *         @OA\JsonContent(
     *             @OA\Property(property="default_algorithm", type="string", example="rule_v1"),
     *             @OA\Property(property="algorithms", type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="key", type="string", example="rule_v1"),
     *                     @OA\Property(property="name", type="string", example="Balanced Rule-Based Ranking"),
     *                     @OA\Property(property="description", type="string", example="Balanced ranking using behavior, quality, popularity, rating, and diversity."),
     *                     @OA\Property(property="weights", type="object")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function algorithms(): JsonResponse
    {
        return response()->json([
            'default_algorithm' => config('recommendations.default_algorithm'),
            'algorithms' => $this->engine->availableAlgorithms(),
        ]);
    }
}
