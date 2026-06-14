<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Admin Places",
 *     description="Admin-only place endpoints"
 * )
 */
    *     @OA\RequestBody(
    *         required=true,
    *         @OA\JsonContent(
    *             required={"title","location_lat","location_lng","city"},
    *             @OA\Property(property="title", type="string", example="Pyramids of Giza"),
    *             @OA\Property(property="description", type="string", example="Historic landmark"),
    *             @OA\Property(property="location_lat", type="number", format="float", example=29.9792),
    *             @OA\Property(property="location_lng", type="number", format="float", example=31.1342),
    *             @OA\Property(property="city", type="string", example="Giza"),
    *             @OA\Property(property="images", type="array", @OA\Items(type="string", format="binary"))
    *         )
    *     ),
class AdminPlaceController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService)
    {
    }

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

        $imageFiles = $request->file('images', []);

        $place = DB::transaction(function () use ($data, $imageFiles): Place {
            $place = Place::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'location_lat' => $data['location_lat'],
                'location_lng' => $data['location_lng'],
                'city' => $data['city'],
                'status' => 'Approved',
                'added_by' => null,
            ]);

            foreach (array_values($imageFiles) as $index => $imageFile) {
                PlaceImage::create([
                    'place_id' => $place->id,
                    'image_url' => $this->imageUploadService->upload($imageFile),
                    'is_main_image' => $index === 0,
                ]);
            }

            return $place->load('images');
        });

        return response()->json([
            'message' => 'Place created and approved successfully.',
            'data' => $place,
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/api/admin/places/pending",
     *     tags={"Admin Places"},
     *     summary="Get pending places",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="per_page", in="query", required=false, @OA\Schema(type="integer", example=15)),
     *     @OA\Response(response=200, description="Success"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function pendingPlaces(Request $request): JsonResponse
    {
        $places = Place::query()
            ->where('status', 'Pending')
            ->with('images')
            ->latest('id')
            ->paginate((int) $request->input('per_page', 15));

        return response()->json($places);
    }

    /**
     * @OA\Patch(
     *     path="/api/admin/places/{id}/approve",
     *     tags={"Admin Places"},
     *     summary="Approve a place",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Approved"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function approve(int $id): JsonResponse
    {
        $place = Place::findOrFail($id);
        $place->update(['status' => 'Approved']);

        return response()->json([
            'message' => 'Place approved successfully.',
            'data' => $place->load('images'),
        ]);
    }

    /**
     * @OA\Patch(
     *     path="/api/admin/places/{id}",
     *     tags={"Admin Places"},
     *     summary="Update a place and manage images",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="title", type="string", example="Updated title"),
     *             @OA\Property(property="description", type="string", example="Updated description"),
     *             @OA\Property(property="location_lat", type="number", format="float", example=30.05),
     *             @OA\Property(property="location_lng", type="number", format="float", example=31.24),
     *             @OA\Property(property="city", type="string", example="Giza"),
     *             @OA\Property(property="images", type="array", @OA\Items(type="string", format="binary")),
     *             @OA\Property(property="delete_image_ids", type="array", @OA\Items(type="integer", example=3))
     *         )
     *     ),
     *     @OA\Response(response=200, description="Updated"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'location_lat' => ['sometimes', 'numeric'],
            'location_lng' => ['sometimes', 'numeric'],
            'city' => ['sometimes', 'string', 'max:255'],
            'images' => ['nullable', 'array'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'delete_image_ids' => ['nullable', 'array'],
            'delete_image_ids.*' => ['integer'],
        ]);

        $place = DB::transaction(function () use ($data, $request, $id): Place {
            $place = Place::query()->with('images')->findOrFail($id);

            $place->fill(array_filter([
                'title' => $data['title'] ?? null,
                'description' => $data['description'] ?? null,
                'location_lat' => $data['location_lat'] ?? null,
                'location_lng' => $data['location_lng'] ?? null,
                'city' => $data['city'] ?? null,
            ], static fn ($value) => $value !== null))->save();

            $deleteImageIds = $data['delete_image_ids'] ?? [];

            if ($deleteImageIds !== []) {
                $imagesToDelete = PlaceImage::query()
                    ->where('place_id', $place->id)
                    ->whereIn('id', $deleteImageIds)
                    ->get();

                foreach ($imagesToDelete as $image) {
                    $this->deleteStoredImage($image->image_url);
                    $image->delete();
                }
            }

            $uploadedImages = $request->file('images', []);
            foreach (array_values($uploadedImages) as $imageFile) {
                PlaceImage::create([
                    'place_id' => $place->id,
                    'image_url' => $this->imageUploadService->upload($imageFile),
                    'is_main_image' => false,
                ]);
            }

            $this->normalizeMainImage($place->id);

            return $place->fresh()->load('images');
        });

        return response()->json([
            'message' => 'Place updated successfully.',
            'data' => $place,
        ]);
    }

    private function deleteStoredImage(string $url): void
    {
        $disk = config('filesystems.default');
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $prefix = trim(parse_url((string) config("filesystems.disks.{$disk}.url"), PHP_URL_PATH) ?: '', '/');
        $relativePath = $prefix !== '' ? ltrim(preg_replace('#^' . preg_quote($prefix, '#') . '#', '', ltrim($path, '/')), '/') : ltrim($path, '/');

        if ($relativePath !== '') {
            Storage::disk($disk)->delete($relativePath);
        }
    }

    private function normalizeMainImage(int $placeId): void
    {
        $images = PlaceImage::query()
            ->where('place_id', $placeId)
            ->orderByDesc('is_main_image')
            ->orderBy('id')
            ->get();

        if ($images->isEmpty()) {
            return;
        }

        $mainImage = $images->firstWhere('is_main_image', true) ?? $images->first();

        PlaceImage::query()
            ->where('place_id', $placeId)
            ->update(['is_main_image' => false]);

        $mainImage->update(['is_main_image' => true]);
    }
}