<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OTPService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;


use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Auth",
 *     description="Authentication endpoints"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="bearerAuth",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT"
 * )
 */
class AuthController extends Controller
{
    public function __construct(private readonly OTPService $otpService)
    {
    }

    /**
     * @OA\Post(
     *     path="/auth/register-or-signin",
     *     tags={"Auth"},
     *     summary="Register or sign in",
     *     description="Creates a new account if the user doesn't exist, then sends a one-time OTP via Email or WhatsApp.",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="email", type="string", format="email", example="user@example.com", nullable=true,
     *                 description="Required if phone_number is omitted"),
     *             @OA\Property(property="phone_number", type="string", example="+963911000000", nullable=true,
     *                 description="Required if email is omitted"),
     *             @OA\Property(property="name", type="string", example="Ahmed", nullable=true,
     *                 description="Optional display name for new accounts")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="OTP sent successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="OTP sent successfully."),
     *             @OA\Property(property="user_id", type="integer", example=1),
     *             @OA\Property(property="channel", type="string", enum={"Email","WhatsApp"}, example="Email"),
     *             @OA\Property(property="expires_at", type="string", format="date-time", example="2026-06-30T12:05:00Z")
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error — email or phone_number required")
     * )
     */
    public function registerOrSignIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'required_without_all:phone_number,phone'],
            'phone_number' => ['nullable', 'string', 'required_without_all:email,phone'],
            'phone' => ['nullable', 'string', 'required_without_all:email,phone_number'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $email = $data['email'] ?? null;
        $phoneNumber = $data['phone_number'] ?? $data['phone'] ?? null;

        $user = $this->findUser($email, $phoneNumber);

        if (! $user) {
            $user = User::create([
                'name' => $data['name'] ?? $this->buildDefaultName($email, $phoneNumber),
                'email' => $email,
                'phone_number' => $phoneNumber,
                'role' => 'User',
                'is_verified' => false,
            ]);
        }

        $tokenMeta = $this->otpService->createAndSend($user);

        return response()->json([
            'message' => 'OTP sent successfully.',
            'user_id' => $user->id,
            'channel' => $tokenMeta['channel'],
            'expires_at' => $tokenMeta['expires_at'],
        ]);
    }

    /**
     * @OA\Post(
     *     path="/auth/verify-otp",
     *     tags={"Auth"},
     *     summary="Verify OTP and receive JWT token",
     *     description="Validates the OTP sent via registerOrSignIn. Returns a JWT bearer token on success.",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"otp_code"},
     *             @OA\Property(property="email", type="string", format="email", example="user@example.com", nullable=true),
     *             @OA\Property(property="phone_number", type="string", example="+963911000000", nullable=true),
     *             @OA\Property(property="otp_code", type="string", example="123456",
     *                 description="4–6 digit code received via Email or WhatsApp")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="JWT token issued",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="OTP verified successfully."),
     *             @OA\Property(property="token", type="string", example="eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."),
     *             @OA\Property(property="token_type", type="string", example="bearer"),
     *             @OA\Property(property="user", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="name", type="string", example="Ahmed"),
     *                 @OA\Property(property="email", type="string", example="user@example.com"),
     *                 @OA\Property(property="phone_number", type="string", nullable=true),
     *                 @OA\Property(property="role", type="string", enum={"Admin","User"}, example="User"),
     *                 @OA\Property(property="is_verified", type="boolean", example=true)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=404, description="User not found"),
     *     @OA\Response(response=422, description="Invalid or expired OTP")
     * )
     */
    public function verifyOTP(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'required_without_all:phone_number,phone'],
            'phone_number' => ['nullable', 'string', 'required_without_all:email,phone'],
            'phone' => ['nullable', 'string', 'required_without_all:email,phone_number'],
            'otp_code' => ['required', 'string', 'digits_between:4,6'],
        ]);

        $email = $data['email'] ?? null;
        $phoneNumber = $data['phone_number'] ?? $data['phone'] ?? null;

        $user = $this->findUser($email, $phoneNumber);

        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $token = DB::table('verification_tokens')
            ->where('user_id', $user->id)
            ->where('otp_code', $data['otp_code'])
            ->where('is_used', false)
            ->where('expires_at', '>', Carbon::now())
            ->latest('id')
            ->first();

        if (! $token) {
            return response()->json(['message' => 'Invalid or expired OTP.'], 422);
        }

        DB::transaction(function () use ($user, $token): void {
            DB::table('verification_tokens')
                ->where('id', $token->id)
                ->update(['is_used' => true]);

            $user->forceFill(['is_verified' => true])->save();
        });

        $jwtToken = JWTAuth::fromUser($user);

        return response()->json([
            'message' => 'OTP verified successfully.',
            'token' => $jwtToken,
            'token_type' => 'bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'role' => $user->role,
                'is_verified' => true,
            ],
        ]);
    }

    private function buildDefaultName(?string $email, ?string $phoneNumber): string
    {
        if ($email) {
            $name = Str::before($email, '@');

            return Str::title(Str::of($name)->replace(['.', '_', '-'], ' ')->toString());
        }

        return 'User ' . substr((string) $phoneNumber, -4);
    }

    /**
     * @OA\Get(
     *     path="/auth/me",
     *     tags={"Auth"},
     *     summary="Get authenticated user",
     *     description="Returns the current user's profile along with their travel preferences.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="User profile and preferences",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="name", type="string", example="Ahmed"),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="phone_number", type="string", nullable=true),
     *                 @OA\Property(property="role", type="string", enum={"Admin","User"}),
     *                 @OA\Property(property="is_verified", type="boolean"),
     *                 @OA\Property(property="preferences", type="object", nullable=true)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function me(): JsonResponse
    {
        $user = auth('api')->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'data' => [
                'id'           => $user->id,
                'name'         => $user->name,
                'email'        => $user->email,
                'phone_number' => $user->phone_number,
                'role'         => $user->role,
                'is_verified'  => (bool) $user->is_verified,
                'preferences'  => $user->preferences,
            ],
        ]);
    }

    private function findUser(?string $email, ?string $phoneNumber): ?User
    {
        return User::query()
            ->where(function ($query) use ($email, $phoneNumber): void {
                if ($email) {
                    $query->where('email', $email);
                }

                if ($phoneNumber) {
                    if ($email) {
                        $query->orWhere('phone_number', $phoneNumber);

                        return;
                    }

                    $query->where('phone_number', $phoneNumber);
                }
            })
            ->first();
    }

    public function refresh()
    {
        return response()->json([
            'success' => true,
            'token' => auth()->refresh(),
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60,
        ]);
    }

    public function logout()
    {
        auth()->logout();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.'
        ]);
    }
}