<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Http\Resources\PlanDetailResource;
use App\Http\Resources\PlanResource;
use App\Models\Itinerary;
use App\Services\Plan\PlanDuplicateService;
use App\Services\Plan\PlanPdfService;
use App\Services\Plan\PlanService;
use App\Services\Plan\PlanShareService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @OA\Tag(
 *     name="Plans",
 *     description="Personal travel plans (places, order, times, notes) — not guided tours or bookings"
 * )
 */
class PlanController extends Controller
{
    public function __construct(
        private readonly PlanService $planService,
        private readonly PlanDuplicateService $duplicateService,
        private readonly PlanShareService $shareService,
        private readonly PlanPdfService $pdfService,
    ) {}

    /**
     * @OA\Get(
     *     path="/plans",
     *     tags={"Plans"},
     *     summary="List personal plans",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(response=200, description="Paginated plans"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        $plans = $this->planService->listForUser(auth('api')->user());

        return PlanResource::collection($plans)->response();
    }

    /**
     * @OA\Post(
     *     path="/plans",
     *     tags={"Plans"},
     *     summary="Create a personal plan",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"title","governorate"},
     *             @OA\Property(property="title", type="string", example="يوم في دمشق القديمة"),
     *             @OA\Property(property="governorate", type="string", example="Damascus"),
     *             @OA\Property(property="city", type="string", nullable=true, example="Old Damascus"),
     *             @OA\Property(property="trip_type", type="string", nullable=true, example="solo"),
     *             @OA\Property(property="budget_tier", type="string", enum={"free","low","medium","high"}, nullable=true),
     *             @OA\Property(property="language", type="string", example="ar"),
     *             @OA\Property(property="status", type="string", enum={"draft","active","archived"}, example="draft"),
     *             @OA\Property(property="source", type="string", example="user"),
     *             @OA\Property(property="summary", type="string", nullable=true),
     *             @OA\Property(property="start_date", type="string", format="date", nullable=true),
     *             @OA\Property(property="end_date", type="string", format="date", nullable=true),
     *             @OA\Property(
     *                 property="items",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     required={"place_id","day_number","visit_order"},
     *                     @OA\Property(property="place_id", type="integer", example=1),
     *                     @OA\Property(property="day_number", type="integer", example=1),
     *                     @OA\Property(property="visit_order", type="integer", example=1),
     *                     @OA\Property(property="planned_date", type="string", format="date", nullable=true),
     *                     @OA\Property(property="start_time", type="string", example="09:00", nullable=true),
     *                     @OA\Property(property="end_time", type="string", example="11:00", nullable=true),
     *                     @OA\Property(property="estimated_visit_minutes", type="integer", nullable=true),
     *                     @OA\Property(property="notes", type="string", nullable=true)
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=201, description="Plan created"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(StorePlanRequest $request): JsonResponse
    {
        $plan = $this->planService->create(auth('api')->user(), $request->validated());

        return response()->json([
            'data' => new PlanDetailResource($plan),
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/plans/{id}",
     *     tags={"Plans"},
     *     summary="Get plan details",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Plan details with items"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function show(Itinerary $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        return response()->json([
            'data' => new PlanDetailResource($this->planService->show($plan)),
        ]);
    }

    /**
     * @OA\Put(
     *     path="/plans/{id}",
     *     tags={"Plans"},
     *     summary="Update a plan (full replace of items when items is sent)",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="title", type="string"),
     *             @OA\Property(property="items", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(response=200, description="Plan updated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function update(UpdatePlanRequest $request, Itinerary $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        $updated = $this->planService->update($plan, $request->validated());

        return response()->json([
            'data' => new PlanDetailResource($updated),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/plans/{id}",
     *     tags={"Plans"},
     *     summary="Delete a plan",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Plan deleted"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function destroy(Itinerary $plan): JsonResponse
    {
        $this->authorize('delete', $plan);

        $this->planService->delete($plan);

        return response()->json([
            'message' => 'تم حذف الخطة.',
        ]);
    }

    /**
     * @OA\Post(
     *     path="/plans/{id}/duplicate",
     *     tags={"Plans"},
     *     summary="Duplicate a plan",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=201, description="Plan duplicated"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function duplicate(Itinerary $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $copy = $this->duplicateService->duplicate($plan);

        return response()->json([
            'data' => new PlanDetailResource($copy),
        ], 201);
    }

    /**
     * @OA\Post(
     *     path="/plans/{id}/share",
     *     tags={"Plans"},
     *     summary="Generate a share link for the plan",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(
     *         response=200,
     *         description="Share link generated",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="share_token", type="string"),
     *                 @OA\Property(property="share_url", type="string"),
     *                 @OA\Property(property="is_public", type="boolean"),
     *                 @OA\Property(property="shared_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function share(Itinerary $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        return response()->json([
            'data' => $this->shareService->share($plan),
        ]);
    }

    /**
     * @OA\Get(
     *     path="/plans/{id}/export/pdf",
     *     tags={"Plans"},
     *     summary="Export plan as PDF",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="PDF file download"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function exportPdf(Itinerary $plan): BinaryFileResponse|StreamedResponse
    {
        $this->authorize('view', $plan);

        return $this->pdfService->download($plan);
    }
}
