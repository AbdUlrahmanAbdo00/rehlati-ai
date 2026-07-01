<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Models\UserPreference;
use App\Services\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Recommendations",
 *     description="AI-powered place recommendations based on user preferences"
 * )
 */
class RecommendationController extends Controller
{
    public function __construct(private readonly RecommendationService $recommender) {}

    /**
     * @OA\Get(
     *     path="/recommendations",
     *     tags={"Recommendations"},
     *     summary="Get personalized place recommendations",
     *     description="Returns places ranked by a composite score: category preference dot-product (50%) + group suitability (30%) + Haversine proximity (20%). Authenticated users get their saved preferences; guests use the query-param overrides or neutral defaults. Hard filters: budget tier, safety_status=open, mobility and children constraints.",
     *     @OA\Parameter(name="group_type", in="query", required=false,
     *         @OA\Schema(type="string", enum={"solo","couple","friends","family"}, example="family")),
     *     @OA\Parameter(name="budget_tier", in="query", required=false,
     *         description="Only places at or below this budget level are returned",
     *         @OA\Schema(type="string", enum={"free","low","medium","high"}, example="medium")),
     *     @OA\Parameter(name="governorate", in="query", required=false,
     *         @OA\Schema(type="string", example="Idlib")),
     *     @OA\Parameter(name="lat", in="query", required=false,
     *         description="User latitude — used for proximity scoring",
     *         @OA\Schema(type="number", format="float", example=35.93)),
     *     @OA\Parameter(name="lng", in="query", required=false,
     *         @OA\Schema(type="number", format="float", example=36.63)),
     *     @OA\Parameter(name="radius_km", in="query", required=false,
     *         description="Hard radius filter around lat/lng. Requires both lat and lng.",
     *         @OA\Schema(type="number", format="float", minimum=1, maximum=500, example=50)),
     *     @OA\Parameter(name="limit", in="query", required=false,
     *         @OA\Schema(type="integer", minimum=1, maximum=50, default=20, example=10)),
     *     @OA\Response(
     *         response=200,
     *         description="Ranked recommendation list",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="score", type="number", format="float", example=0.7812),
     *                     @OA\Property(property="place", type="object",
     *                         description="PlaceResource object")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="total", type="integer", example=10),
     *                 @OA\Property(property="group_type", type="string", example="family"),
     *                 @OA\Property(property="budget_tier", type="string", example="medium"),
     *                 @OA\Property(property="governorate", type="string", nullable=true, example="Idlib")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'group_type'  => ['sometimes', 'in:solo,couple,friends,family'],
            'budget_tier' => ['sometimes', 'in:free,low,medium,high'],
            'governorate' => ['sometimes', 'string', 'max:100'],
            'lat'         => ['sometimes', 'numeric', 'between:-90,90'],
            'lng'         => ['sometimes', 'numeric', 'between:-180,180'],
            'radius_km'   => ['sometimes', 'numeric', 'min:1', 'max:500'],
            'limit'       => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $user  = auth('api')->user();
        $prefs = $user?->preferences ?? $this->guestPrefs($params);

        $results = $this->recommender->recommend($prefs, $params);

        return response()->json([
            'data' => $results->map(fn ($item) => [
                'score' => $item['score'],
                'place' => new PlaceResource($item['place']),
            ]),
            'meta' => [
                'total'      => $results->count(),
                'group_type' => $params['group_type'] ?? $prefs->group_type,
                'budget_tier'=> $params['budget_tier'] ?? $prefs->max_budget_tier,
                'governorate'=> $params['governorate'] ?? null,
            ],
        ]);
    }

    // Build temporary preferences from query params for unauthenticated users
    private function guestPrefs(array $params): UserPreference
    {
        $prefs = new UserPreference([
            'group_type'      => $params['group_type']  ?? 'solo',
            'max_budget_tier' => $params['budget_tier'] ?? 'medium',
            'mobility_limited'=> false,
            'has_children'    => false,
        ]);

        // Set neutral weights
        foreach (['w_historical', 'w_religious', 'w_nature', 'w_cultural', 'w_culinary', 'w_entertainment', 'w_lifestyle'] as $col) {
            $prefs->{$col} = 0.5;
        }

        return $prefs;
    }
}
