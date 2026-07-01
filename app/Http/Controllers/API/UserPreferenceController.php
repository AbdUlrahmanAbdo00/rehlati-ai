<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Preferences",
 *     description="Manage the authenticated user's travel preferences"
 * )
 */
class UserPreferenceController extends Controller
{
    /**
     * @OA\Get(
     *     path="/preferences",
     *     tags={"Preferences"},
     *     summary="Get user preferences",
     *     description="Returns the current user's travel preferences. Creates a default record if none exists yet.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="User preferences",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="group_type", type="string", enum={"solo","couple","friends","family"}, example="solo"),
     *                 @OA\Property(property="max_budget_tier", type="string", enum={"free","low","medium","high"}, example="medium"),
     *                 @OA\Property(property="w_historical", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_religious", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_nature", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_cultural", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_culinary", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_entertainment", type="number", format="float", example=0.5),
     *                 @OA\Property(property="w_lifestyle", type="number", format="float", example=0.5),
     *                 @OA\Property(property="trip_days", type="integer", nullable=true, example=3),
     *                 @OA\Property(property="max_hours_per_day", type="integer", nullable=true, example=8),
     *                 @OA\Property(property="has_children", type="boolean", example=false),
     *                 @OA\Property(property="mobility_limited", type="boolean", example=false),
     *                 @OA\Property(property="nationality", type="string", nullable=true, example="Syrian"),
     *                 @OA\Property(property="age", type="integer", nullable=true, example=28)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function show(): JsonResponse
    {
        $user = auth('api')->user();
        $prefs = $user->preferences ?? $this->defaults($user->id);

        return response()->json(['data' => $prefs]);
    }

    /**
     * @OA\Post(
     *     path="/preferences",
     *     tags={"Preferences"},
     *     summary="Save or update user preferences",
     *     description="Creates or updates the authenticated user's travel preferences. All fields are optional — only send the ones you want to change.",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="w_historical", type="number", format="float", minimum=0, maximum=1, example=0.8,
     *                 description="Weight for historical/heritage places (0.0 – 1.0)"),
     *             @OA\Property(property="w_religious", type="number", format="float", minimum=0, maximum=1, example=0.3),
     *             @OA\Property(property="w_nature", type="number", format="float", minimum=0, maximum=1, example=0.7),
     *             @OA\Property(property="w_cultural", type="number", format="float", minimum=0, maximum=1, example=0.5),
     *             @OA\Property(property="w_culinary", type="number", format="float", minimum=0, maximum=1, example=0.6),
     *             @OA\Property(property="w_entertainment", type="number", format="float", minimum=0, maximum=1, example=0.4),
     *             @OA\Property(property="w_lifestyle", type="number", format="float", minimum=0, maximum=1, example=0.5),
     *             @OA\Property(property="max_budget_tier", type="string", enum={"free","low","medium","high"}, example="medium"),
     *             @OA\Property(property="trip_days", type="integer", minimum=1, maximum=30, example=3),
     *             @OA\Property(property="max_hours_per_day", type="integer", minimum=1, maximum=16, example=8),
     *             @OA\Property(property="group_type", type="string", enum={"solo","couple","friends","family"}, example="family"),
     *             @OA\Property(property="has_children", type="boolean", example=true),
     *             @OA\Property(property="mobility_limited", type="boolean", example=false),
     *             @OA\Property(property="nationality", type="string", nullable=true, example="Syrian"),
     *             @OA\Property(property="age", type="integer", minimum=1, maximum=120, nullable=true, example=28)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Preferences saved",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="تم حفظ تفضيلاتك."),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function upsert(Request $request): JsonResponse
    {
        $data = $request->validate([
            'w_historical'    => ['sometimes', 'numeric', 'between:0,1'],
            'w_religious'     => ['sometimes', 'numeric', 'between:0,1'],
            'w_nature'        => ['sometimes', 'numeric', 'between:0,1'],
            'w_cultural'      => ['sometimes', 'numeric', 'between:0,1'],
            'w_culinary'      => ['sometimes', 'numeric', 'between:0,1'],
            'w_entertainment' => ['sometimes', 'numeric', 'between:0,1'],
            'w_lifestyle'     => ['sometimes', 'numeric', 'between:0,1'],
            'max_budget_tier' => ['sometimes', 'in:free,low,medium,high'],
            'trip_days'       => ['sometimes', 'integer', 'min:1', 'max:30'],
            'max_hours_per_day'=> ['sometimes', 'integer', 'min:1', 'max:16'],
            'group_type'      => ['sometimes', 'in:solo,couple,friends,family'],
            'has_children'    => ['sometimes', 'boolean'],
            'mobility_limited'=> ['sometimes', 'boolean'],
            'nationality'     => ['sometimes', 'nullable', 'string', 'max:100'],
            'age'             => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $user = auth('api')->user();

        $prefs = UserPreference::updateOrCreate(
            ['user_id' => $user->id],
            $data
        );

        return response()->json([
            'message' => 'تم حفظ تفضيلاتك.',
            'data'    => $prefs,
        ]);
    }

    private function defaults(int $userId): UserPreference
    {
        return UserPreference::create(['user_id' => $userId])->fresh();
    }
}
