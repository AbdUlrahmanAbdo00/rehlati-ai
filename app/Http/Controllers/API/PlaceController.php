<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Places",
 *     description="User place endpoints"
 * )
 */

class PlaceController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $places = Place::query()
            ->where('status', 'Approved')
            ->when($request->filled('city'), function ($query) use ($request): void {
                $query->where('city', $request->query('city'));
            })
            ->with('images')
            ->latest('id')
            ->paginate((int) $request->input('per_page', 15));

        return response()->json($places);
    }

    /**
     * @OA\Post(
     *     path="/api/places",
     *     tags={"Places"},
     *     summary="Create a place request",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"title","location_lat","location_lng","city"},
     *             @OA\Property(property="title", type="string", example="Museum of Cairo"),
     *             @OA\Property(property="description", type="string", example="Popular tourist destination"),
     *             @OA\Property(property="location_lat", type="number", format="float", example=30.0444),
     *             @OA\Property(property="location_lng", type="number", format="float", example=31.2357),
     *             @OA\Property(property="city", type="string", example="Cairo"),
     *             @OA\Property(property="images", type="array", @OA\Items(type="string", format="binary"))
     *         )
     *     ),
     *     @OA\Response(response=201, description="Created"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'location_lat' => ['required', 'numeric'],
            'location_lng' => ['required', 'numeric'],
            'city' => ['required', 'string', 'max:255'],
            'images' => ['nullable', 'array'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ]);

        $user = auth('api')->user();
        $imageFiles = $request->file('images', []);

        $place = DB::transaction(function () use ($data, $user, $imageFiles): Place {
            $place = Place::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'location_lat' => $data['location_lat'],
                'location_lng' => $data['location_lng'],
                'city' => $data['city'],
                'status' => 'Pending',
                'added_by' => $user?->id,
            ]);

            foreach (array_values($imageFiles) as $index => $imageFile) {
                $imageUrl = $this->imageUploadService->upload($imageFile);

                PlaceImage::create([
                    'place_id' => $place->id,
                    'image_url' => $imageUrl,
                    'is_main_image' => $index === 0,
                ]);
            }

            return $place->load('images');
        });

        return response()->json([
            'message' => 'Place submitted successfully.',
            'data' => $place,
        ], 201);
    }
}