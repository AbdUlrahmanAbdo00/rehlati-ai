<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpsertPlaceRatingRequest;
use App\Http\Resources\PlaceRatingResource;
use App\Models\Place;
use App\Models\PlaceRating;
use App\Services\Ratings\PlaceRatingService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Place Ratings",
 *     description="Local ratings combined with the original Google aggregate using a weighted average"
 * )
 */
class PlaceRatingController extends Controller
{
    public function __construct(private readonly PlaceRatingService $ratingService) {}

    /**
     * @OA\Get(
     *     path="/places/{id}/ratings",
     *     tags={"Place Ratings"},
     *     summary="List local ratings and reviews",
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Paginated local ratings"),
     *     @OA\Response(response=404, description="Approved place not found")
     * )
     */
    public function index(Place $place): JsonResponse
    {
        abort_unless($place->status === 'Approved', 404);

        return PlaceRatingResource::collection(
            $place->ratings()->latest()->paginate(15)
        )->response();
    }

    /**
     * @OA\Get(
     *     path="/places/{id}/rating",
     *     tags={"Place Ratings"},
     *     summary="Get the authenticated user's rating",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="User rating or null"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function showMine(Place $place): JsonResponse
    {
        abort_unless($place->status === 'Approved', 404);

        $rating = PlaceRating::query()
            ->where('user_id', auth('api')->id())
            ->where('place_id', $place->id)
            ->first();

        return response()->json([
            'data' => $rating ? new PlaceRatingResource($rating) : null,
        ]);
    }

    /**
     * @OA\Put(
     *     path="/places/{id}/rating",
     *     tags={"Place Ratings"},
     *     summary="Create or update the authenticated user's rating",
     *     description="Keeps Google values unchanged and recalculates combined_rating = (google_rating * google_reviews_count + local rating sum) / combined_reviews_count.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"rating"},
     *
     *         @OA\Property(property="rating", type="integer", minimum=1, maximum=5, example=5),
     *         @OA\Property(property="review_text", type="string", nullable=true),
     *         @OA\Property(property="visited_at", type="string", format="date", nullable=true),
     *         @OA\Property(property="event_uuid", type="string", format="uuid", nullable=true)
     *     )),
     *
     *     @OA\Response(response=200, description="Rating saved and combined aggregate recalculated"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function upsert(UpsertPlaceRatingRequest $request, Place $place): JsonResponse
    {
        abort_unless($place->status === 'Approved', 404);

        $rating = $this->ratingService->upsert(auth('api')->user(), $place, $request->validated());
        $place->refresh();

        return response()->json([
            'message' => 'Rating saved.',
            'data' => new PlaceRatingResource($rating),
            'aggregate' => $this->aggregate($place),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/places/{id}/rating",
     *     tags={"Place Ratings"},
     *     summary="Delete the authenticated user's rating",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Rating deleted and aggregate recalculated"),
     *     @OA\Response(response=404, description="Rating not found")
     * )
     */
    public function destroy(Place $place): JsonResponse
    {
        abort_unless($place->status === 'Approved', 404);
        abort_unless($this->ratingService->delete(auth('api')->user(), $place), 404, 'Rating not found.');
        $place->refresh();

        return response()->json([
            'message' => 'Rating deleted.',
            'aggregate' => $this->aggregate($place),
        ]);
    }

    private function aggregate(Place $place): array
    {
        return [
            'google_rating' => $place->google_rating,
            'google_reviews_count' => $place->google_reviews_count,
            'local_rating' => $place->averageRating(),
            'local_reviews_count' => $place->ratings()->count(),
            'combined_rating' => $place->combined_rating,
            'combined_reviews_count' => $place->combined_reviews_count,
        ];
    }
}
