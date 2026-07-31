<?php

namespace App\Http\Controllers\API;

use App\Enums\RecommendationInteractionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceDetailResource;
use App\Http\Resources\PlaceMediaResource;
use App\Http\Resources\PlaceResource;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\PlaceMedia;
use App\Services\ImageUploadService;
use App\Services\Recommendations\InteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Places",
 *     description="Browse, search, and submit places"
 * )
 */
class PlaceController extends Controller
{
    public function __construct(
        private readonly ImageUploadService $imageUploadService,
        private readonly InteractionService $interactionService
    ) {}

    /**
     * @OA\Get(
     *     path="/places",
     *     tags={"Places"},
     *     summary="List approved places",
     *     description="Returns a paginated list of approved places, sorted by popularity. Supports multiple filters.",
     *
     *     @OA\Parameter(name="governorate", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="Idlib")),
     *
     *     @OA\Parameter(name="city", in="query", required=false,
     *
     *         @OA\Schema(type="string", example="Idlib City")),
     *
     *     @OA\Parameter(name="category", in="query", required=false,
     *
     *         @OA\Schema(type="string",
     *             enum={"Historical","Religious","Nature","Cultural_Hub","Culinary","Entertainment","Lifestyle","Accommodation"})),
     *
     *     @OA\Parameter(name="budget_tier", in="query", required=false,
     *
     *         @OA\Schema(type="string", enum={"free","low","medium","high"})),
     *
     *     @OA\Parameter(name="cultural_vibe", in="query", required=false,
     *
     *         @OA\Schema(type="string",
     *             enum={"Traditional_Tarab","Modern_Fusion","Youth_Hub","Bohemian_Art","Historical_Educational","Quiet_Contemplative","Vibrant_Nightlife"})),
     *
     *     @OA\Parameter(name="safety_status", in="query", required=false,
     *
     *         @OA\Schema(type="string", enum={"open","temporarily_closed","permanently_closed"})),
     *
     *     @OA\Parameter(name="per_page", in="query", required=false,
     *
     *         @OA\Schema(type="integer", default=15, example=15)),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Paginated list of places",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="data", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="current_page", type="integer"),
     *                 @OA\Property(property="last_page", type="integer"),
     *                 @OA\Property(property="per_page", type="integer"),
     *                 @OA\Property(property="total", type="integer")
     *             )
     *         )
     *     )
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $query = Place::query()->where('status', 'Approved');

        if ($request->filled('governorate')) {
            $query->where('governorate', $request->query('governorate'));
        }
        if ($request->filled('city')) {
            $query->where('city', $request->query('city'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->filled('budget_tier')) {
            $query->where('budget_tier', $request->query('budget_tier'));
        }
        if ($request->filled('cultural_vibe')) {
            $query->where('cultural_vibe', $request->query('cultural_vibe'));
        }
        if ($request->filled('safety_status')) {
            $query->where('safety_status', $request->query('safety_status'));
        }

        $places = $query
            ->with(['images'])
            ->orderByDesc('popularity_score')
            ->paginate((int) $request->input('per_page', 15));

        return response()->json([
            'data' => PlaceResource::collection($places->items()),
            'meta' => [
                'current_page' => $places->currentPage(),
                'last_page' => $places->lastPage(),
                'per_page' => $places->perPage(),
                'total' => $places->total(),
            ],
        ]);
    }

    /**
     * @OA\Get(
     *     path="/places/{id}",
     *     tags={"Places"},
     *     summary="Get place details",
     *     description="Returns full details of a single approved place, including images, tags, demographics, opening hours, and AI tips.",
     *
     *     @OA\Parameter(name="id", in="path", required=true,
     *
     *         @OA\Schema(type="integer", example=1)),
     *
     *     @OA\Parameter(name="X-Event-UUID", in="header", required=false,
     *         description="Optional idempotency UUID for authenticated behavior tracking", @OA\Schema(type="string", format="uuid")),
     *     @OA\Parameter(name="X-Session-Id", in="header", required=false,
     *         description="Suppresses repeated place views within 15 minutes", @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Place detail object"),
     *     @OA\Response(response=404, description="Place not found or not approved")
     * )
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $place = Place::where('status', 'Approved')
            ->with(['images', 'media', 'tags', 'demographics', 'openingHours', 'aiTips', 'ratings'])
            ->findOrFail($id);

        if ($user = auth('api')->user()) {
            $this->interactionService->recordOnceWithin(
                $user,
                $place,
                RecommendationInteractionType::PlaceView->value,
                'places.show',
                [],
                $this->interactionContext($request),
                15
            );
        }

        return response()->json(['data' => new PlaceDetailResource($place)]);
    }

    /**
     * @OA\Get(
     *     path="/places/{id}/media",
     *     tags={"Places"},
     *     summary="List public media for a place",
     *     description="Returns ready videos for a single approved place, ordered by primary flag and sort order.",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Place media list"),
     *     @OA\Response(response=404, description="Place not found or not approved")
     * )
     */
    public function media(int $id): JsonResponse
    {
        $place = Place::query()
            ->where('status', 'Approved')
            ->findOrFail($id);

        $media = PlaceMedia::query()
            ->where('place_id', $place->id)
            ->where('media_type', 'video')
            ->where('status', PlaceMedia::STATUS_READY)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => PlaceMediaResource::collection($media),
        ]);
    }

    /**
     * @OA\Get(
     *     path="/places/search",
     *     tags={"Places"},
     *     summary="Search places by name or location",
     *     description="Full-text search across name_ar, name_en, city, and governorate. Returns up to 20 results ordered by popularity.",
     *
     *     @OA\Parameter(name="q", in="query", required=true,
     *         description="Search query — minimum 2 characters",
     *
     *         @OA\Schema(type="string", minLength=2, maxLength=100, example="متحف")),
     *
     *     @OA\Parameter(name="X-Event-UUID", in="header", required=false,
     *         description="Optional idempotency UUID for authenticated search tracking", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(response=200, description="Matching places"),
     *     @OA\Response(response=422, description="Query too short or missing")
     * )
     */
    public function search(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];

        $places = Place::query()
            ->where('status', 'Approved')
            ->where(function ($query) use ($q): void {
                $query->where('name_ar', 'like', "%{$q}%")
                    ->orWhere('name_en', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhere('governorate', 'like', "%{$q}%");
            })
            ->with(['images'])
            ->orderByDesc('popularity_score')
            ->limit(20)
            ->get();

        if ($user = auth('api')->user()) {
            $this->interactionService->recordOnceWithin(
                $user,
                null,
                RecommendationInteractionType::Search->value,
                'places.search',
                ['query' => $q, 'result_count' => $places->count()],
                $this->interactionContext($request),
                5,
                ['query']
            );
        }

        return response()->json(['data' => PlaceResource::collection($places)]);
    }

    /**
     * @OA\Post(
     *     path="/places",
     *     tags={"Places"},
     *     summary="Submit a new place for review",
     *     description="Authenticated users can submit a place. It is saved with status Pending and reviewed by an admin before appearing publicly.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"name_ar","governorate","city","latitude","longitude","category"},
     *
     *                 @OA\Property(property="name_ar", type="string", example="متحف إدلب الوطني"),
     *                 @OA\Property(property="name_en", type="string", example="Idlib National Museum", nullable=true),
     *                 @OA\Property(property="description_ar", type="string", nullable=true),
     *                 @OA\Property(property="governorate", type="string", example="Idlib"),
     *                 @OA\Property(property="city", type="string", example="Idlib City"),
     *                 @OA\Property(property="latitude", type="number", format="float", example=35.9306),
     *                 @OA\Property(property="longitude", type="number", format="float", example=36.6336),
     *                 @OA\Property(property="category", type="string",
     *                     enum={"Historical","Religious","Nature","Cultural_Hub","Culinary","Entertainment","Lifestyle","Accommodation"}),
     *                 @OA\Property(property="images[]", type="array",
     *
     *                     @OA\Items(type="string", format="binary"),
     *                     description="Optional images (jpg, png, webp, avif — max 5 MB each)")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=201, description="Place submitted — pending review"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string'],
            'governorate' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'category' => ['required', 'string', 'in:Historical,Religious,Nature,Cultural_Hub,Culinary,Entertainment,Lifestyle,Accommodation'],
            'images' => ['nullable', 'array'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ]);

        $user = auth('api')->user();
        $imageFiles = $request->file('images', []);

        $place = DB::transaction(function () use ($data, $user, $imageFiles): Place {
            $place = Place::create([
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? $data['name_ar'],
                'description_ar' => $data['description_ar'] ?? null,
                'governorate' => $data['governorate'],
                'city' => $data['city'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'category' => $data['category'],
                'status' => 'Pending',
                'added_by' => $user?->id ?? 1,
            ]);

            foreach (array_values($imageFiles) as $index => $imageFile) {
                PlaceImage::create([
                    'place_id' => $place->id,
                    'image_url' => $this->imageUploadService->upload($imageFile),
                    'is_main_image' => $index === 0,
                    'photo_source' => 'user_upload',
                ]);
            }

            return $place->load('images');
        });

        return response()->json([
            'message' => 'تم إرسال المكان بنجاح وسيُراجَع من قِبَل الإدارة.',
            'data' => new PlaceDetailResource($place),
        ], 201);
    }

    private function interactionContext(Request $request): array
    {
        $eventUuid = $request->header('X-Event-UUID');

        return array_filter([
            'event_uuid' => is_string($eventUuid) && Str::isUuid($eventUuid) ? $eventUuid : null,
            'session_id' => $request->header('X-Session-Id'),
        ]);
    }
}
