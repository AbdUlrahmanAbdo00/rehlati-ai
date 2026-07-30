<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Embeddings",
 *     description="Direct semantic search endpoints based on raw embeddings and cosine similarity"
 * )
 */
class EmbeddingSearchController extends Controller
{
    public function __construct(
        private readonly PlaceSemanticSearch $semanticSearch,
    ) {}

    /**
     * @OA\Get(
     *     path="/embeddings/search",
     *     tags={"Embeddings"},
     *     summary="Find the most similar places by embedding only",
     *     description="Runs an exact cosine search against stored place embeddings without recommendation reranking.",
     *
     *     @OA\Parameter(name="query", in="query", required=true,
     *         description="Natural-language text to compare against stored embeddings",
     *
     *         @OA\Schema(type="string", example="أريد مكان أثري قديم وهادئ للتصوير")),
     *
     *     @OA\Parameter(name="limit", in="query", required=false,
     *
     *         @OA\Schema(type="integer", minimum=1, maximum=50, default=10, example=10)),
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
     *     @OA\Response(
     *         response=200,
     *         description="Semantic search results ordered by similarity",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="query", type="string", example="أريد مكان أثري قديم وهادئ للتصوير"),
     *             @OA\Property(property="limit", type="integer", example=10),
     *             @OA\Property(property="candidate_count", type="integer", example=10),
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="place_id", type="integer", example=149),
     *                     @OA\Property(property="semantic_similarity", type="number", format="float", example=0.9432),
     *                     @OA\Property(property="retrieval_method", type="string", example="exact_cosine"),
     *                     @OA\Property(property="model_name", type="string", example="BAAI/bge-m3"),
     *                     @OA\Property(property="model_version", type="string", example="bge-m3-v1"),
     *                     @OA\Property(property="place", type="object", description="PlaceResource object")
     *                 )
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
        $params = $request->validate([
            'query' => ['required', 'string', 'max:5000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'city' => ['sometimes', 'string', 'max:100'],
            'governorate' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:100'],
            'budget_tier' => ['sometimes', Rule::in(['free', 'low', 'medium', 'high'])],
        ]);

        $limit = (int) ($params['limit'] ?? 10);
        $filters = collect($params)
            ->except(['query', 'limit'])
            ->filter(static fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();

        $results = $this->semanticSearch->search((string) $params['query'], $limit, $filters);
        $places = Place::query()
            ->whereIn('id', $results->pluck('place_id')->all())
            ->with('images')
            ->get()
            ->keyBy('id');

        return response()->json([
            'query' => $params['query'],
            'limit' => $limit,
            'candidate_count' => $results->count(),
            'data' => $results->map(static function (object $result) use ($places): array {
                $place = $places->get($result->place_id);

                return [
                    'place_id' => $result->place_id,
                    'semantic_similarity' => $result->semantic_similarity,
                    'retrieval_method' => $result->retrieval_method,
                    'model_name' => $result->model_name,
                    'model_version' => $result->model_version,
                    'place' => $place ? new PlaceResource($place) : null,
                ];
            })->values(),
        ]);
    }
}
