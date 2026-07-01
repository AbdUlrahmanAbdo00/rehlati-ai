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
class AdminPlaceController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService)
    {
    }

    /**
     * @OA\Post(
     *     path="/admin/places",
     *     tags={"Admin Places"},
     *     summary="Create an approved place directly",
     *     description="Admin-only. Creates a place with status Approved, bypassing the review queue.",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"name_ar","latitude","longitude","city","governorate","category"},
     *                 @OA\Property(property="name_ar", type="string", example="متحف إدلب الوطني"),
     *                 @OA\Property(property="name_en", type="string", nullable=true, example="Idlib National Museum"),
     *                 @OA\Property(property="description_ar", type="string", nullable=true),
     *                 @OA\Property(property="latitude", type="number", format="float", example=35.9306),
     *                 @OA\Property(property="longitude", type="number", format="float", example=36.6336),
     *                 @OA\Property(property="governorate", type="string", example="Idlib"),
     *                 @OA\Property(property="city", type="string", example="Idlib City"),
     *                 @OA\Property(property="category", type="string", enum={"Historical","Religious","Nature","Cultural_Hub","Culinary","Entertainment","Lifestyle","Accommodation"}),
     *                 @OA\Property(property="images[]", type="array",
     *                     @OA\Items(type="string", format="binary"),
     *                     description="Optional images (jpg, png, webp, avif — max 5 MB each)")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=201, description="Place created and approved"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden — not an admin"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name_ar'        => ['required', 'string', 'max:255'],
            'name_en'        => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string'],
            'latitude'       => ['required', 'numeric', 'between:-90,90'],
            'longitude'      => ['required', 'numeric', 'between:-180,180'],
            'governorate'    => ['required', 'string', 'max:100'],
            'city'           => ['required', 'string', 'max:100'],
            'category'       => ['required', 'string', 'in:Historical,Religious,Nature,Cultural_Hub,Culinary,Entertainment,Lifestyle,Accommodation'],
            'images'         => ['nullable', 'array'],
            'images.*'       => ['file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ]);

        $imageFiles = $request->file('images', []);

        $place = DB::transaction(function () use ($data, $imageFiles): Place {
            $place = Place::create([
                'name_ar'        => $data['name_ar'],
                'name_en'        => $data['name_en'] ?? $data['name_ar'],
                'description_ar' => $data['description_ar'] ?? null,
                'latitude'       => $data['latitude'],
                'longitude'      => $data['longitude'],
                'governorate'    => $data['governorate'],
                'city'           => $data['city'],
                'category'       => $data['category'],
                'status'         => 'Approved',
                'added_by'       => auth('api')->id(),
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
     *             @OA\Property(property="name_ar", type="string", example="الاسم المحدَّث"),
     *             @OA\Property(property="name_en", type="string", example="Updated name"),
     *             @OA\Property(property="description_ar", type="string", example="وصف محدَّث"),
     *             @OA\Property(property="latitude", type="number", format="float", example=35.93),
     *             @OA\Property(property="longitude", type="number", format="float", example=36.63),
     *             @OA\Property(property="city", type="string", example="Idlib City"),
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
            'name_ar'          => ['sometimes', 'string', 'max:255'],
            'name_en'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'description_ar'   => ['sometimes', 'nullable', 'string'],
            'latitude'         => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude'        => ['sometimes', 'numeric', 'between:-180,180'],
            'city'             => ['sometimes', 'string', 'max:100'],
            'governorate'      => ['sometimes', 'string', 'max:100'],
            'images'           => ['nullable', 'array'],
            'images.*'         => ['file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'delete_image_ids' => ['nullable', 'array'],
            'delete_image_ids.*' => ['integer'],
        ]);

        $place = DB::transaction(function () use ($data, $request, $id): Place {
            $place = Place::query()->with('images')->findOrFail($id);

            $place->fill(array_filter([
                'name_ar'        => $data['name_ar']        ?? null,
                'name_en'        => $data['name_en']        ?? null,
                'description_ar' => $data['description_ar'] ?? null,
                'latitude'       => $data['latitude']       ?? null,
                'longitude'      => $data['longitude']      ?? null,
                'city'           => $data['city']           ?? null,
                'governorate'    => $data['governorate']    ?? null,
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