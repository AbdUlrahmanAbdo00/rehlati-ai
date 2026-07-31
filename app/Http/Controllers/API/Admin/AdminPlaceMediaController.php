<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceMediaResource;
use App\Jobs\UploadPlaceMediaToCloudinary;
use App\Models\Place;
use App\Models\PlaceMedia;
use App\Services\Media\CloudinaryVideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Admin Place Media",
 *     description="Admin-only place video upload endpoints"
 * )
 */
class AdminPlaceMediaController extends Controller
{
    /**
     * @OA\Post(
     *     path="/admin/places/{place}/media",
     *     tags={"Admin Place Media"},
     *     summary="Queue a remote video for Cloudinary upload",
     *     description="Accepts a temporary or direct video URL, creates a pending media record, and queues a background upload to Cloudinary.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="place", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"source_url"},
     *             @OA\Property(property="source_url", type="string", format="url", example="https://example.com/video.mp4"),
     *             @OA\Property(property="caption", type="string", nullable=true, example="A short sunset clip"),
     *             @OA\Property(property="is_primary", type="boolean", nullable=true, example=false),
     *             @OA\Property(property="sort_order", type="integer", nullable=true, example=0)
     *         )
     *     ),
     *     @OA\Response(response=202, description="Upload queued"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Place not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request, Place $place): JsonResponse
    {
        $data = $request->validate([
            'source_url' => ['required', 'url', 'max:2048'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_primary' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ]);

        $media = DB::transaction(function () use ($place, $data): PlaceMedia {
            $media = PlaceMedia::create([
                'place_id' => $place->id,
                'media_type' => 'video',
                'provider' => 'cloudinary',
                'source_url' => $data['source_url'],
                'status' => PlaceMedia::STATUS_PENDING,
                'caption' => $data['caption'] ?? null,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);

            if ($media->is_primary) {
                PlaceMedia::query()
                    ->where('place_id', $place->id)
                    ->where('id', '!=', $media->id)
                    ->update(['is_primary' => false]);
            }

            UploadPlaceMediaToCloudinary::dispatch($media->id);

            return $media->fresh();
        });

        return response()->json([
            'message' => 'Video upload queued successfully.',
            'data' => new PlaceMediaResource($media),
        ], 202);
    }

    /**
     * @OA\Patch(
     *     path="/admin/places/{place}/media/{media}/primary",
     *     tags={"Admin Place Media"},
     *     summary="Set a video as the primary media for a place",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="place", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="media", in="path", required=true, @OA\Schema(type="integer", example=12)),
     *     @OA\Response(response=200, description="Primary media updated"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Place or media not found")
     * )
     */
    public function makePrimary(Place $place, PlaceMedia $media): JsonResponse
    {
        abort_unless($media->place_id === $place->id, 404);

        $updated = DB::transaction(function () use ($place, $media): PlaceMedia {
            PlaceMedia::query()
                ->where('place_id', $place->id)
                ->update(['is_primary' => false]);

            $media->forceFill(['is_primary' => true])->save();

            return $media->fresh();
        });

        return response()->json([
            'message' => 'Primary media updated successfully.',
            'data' => new PlaceMediaResource($updated),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/admin/places/{place}/media/{media}",
     *     tags={"Admin Place Media"},
     *     summary="Delete a place video from Cloudinary and the database",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="place", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="media", in="path", required=true, @OA\Schema(type="integer", example=12)),
     *     @OA\Response(response=200, description="Media deleted"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Place or media not found")
     * )
     */
    public function destroy(Place $place, PlaceMedia $media, CloudinaryVideoService $cloudinary): JsonResponse
    {
        abort_unless($media->place_id === $place->id, 404);

        DB::transaction(function () use ($media, $cloudinary): void {
            if ($media->cloudinary_public_id) {
                $cloudinary->deleteVideo($media->cloudinary_public_id);
            }

            $media->delete();
        });

        return response()->json([
            'message' => 'Media deleted successfully.',
        ]);
    }
}
