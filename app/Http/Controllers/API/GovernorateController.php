<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Governorates",
 *     description="List Syrian governorates with place counts"
 * )
 */
class GovernorateController extends Controller
{
    /**
     * @OA\Get(
     *     path="/governorates",
     *     tags={"Governorates"},
     *     summary="List all governorates",
     *     description="Returns all governorates that have at least one approved place, ordered by number of places descending.",
     *     @OA\Response(
     *         response=200,
     *         description="List of governorates",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(
     *                     @OA\Property(property="name", type="string", example="Idlib"),
     *                     @OA\Property(property="places_count", type="integer", example=14)
     *                 )
     *             )
     *         )
     *     )
     * )
     */
    public function index(): JsonResponse
    {
        $governorates = Place::query()
            ->where('status', 'Approved')
            ->selectRaw('governorate, COUNT(*) as places_count')
            ->groupBy('governorate')
            ->orderByDesc('places_count')
            ->get()
            ->map(fn ($row) => [
                'name'         => $row->governorate,
                'places_count' => $row->places_count,
            ]);

        return response()->json(['data' => $governorates]);
    }
}
