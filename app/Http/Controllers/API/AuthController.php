<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Services\OTPService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Annotations as OA;
use Tymon\JWTAuth\Facades\JWTAuth;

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
    private const OTP_CHANNELS = ['Email', 'WhatsApp'];

    public function __construct(
        private readonly OTPService $otpService,
        private readonly ImageUploadService $imageUploadService
    ) {
    }

    /**
     * @OA\Post(
     *     path="/auth/login",
     *     tags={"Auth"},
     *     summary="Request OTP for login",
     *     description="Sends an OTP to an existing user by email or phone number.",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="email", type="string", format="email", example="user@example.com", nullable=true),
     *             @OA\Property(property="phone_number", type="string", example="+963911000000", nullable=true),
     *             @OA\Property(property="otp_channel", type="string", enum={"Email","WhatsApp"}, nullable=true, description="Required when both email and phone_number are provided")
     *         )
     *     ),
     *     @OA\Response(response=200, description="OTP sent successfully"),
     *     @OA\Response(response=404, description="User not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function login(Request $request): JsonResponse
    {
        $data = $this->validateContactRequest($request);
        $email = $data['email'] ?? null;
        $phoneNumber = $data['phone_number'] ?? null;
        $requestedChannel = $data['otp_channel'] ?? $data['channel'] ?? null;

        $this->validateChannelChoice($email, $phoneNumber, $requestedChannel);

        $user = $this->findUser($email, $phoneNumber, true);

        if (! $user) {
            return response()->json(['message' => 'User not found. Please register first.'], 404);
        }

        return $this->sendOtpResponse($user, $requestedChannel);
    }

    /**
     * @OA\Post(
     *     path="/auth/register",
     *     tags={"Auth"},
     *     summary="Register a new account",
     *     description="Creates a new user account with the required profile fields, then sends an OTP for verification.",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 @OA\Property(property="email", type="string", format="email", example="user@example.com", nullable=true),
     *                 @OA\Property(property="phone_number", type="string", example="+963911000000", nullable=true),
     *                 @OA\Property(property="otp_channel", type="string", enum={"Email","WhatsApp"}, nullable=true, description="Required when both email and phone_number are provided"),
     *                 @OA\Property(property="name", type="string", example="Ahmed", description="Display name"),
     *                 @OA\Property(property="age", type="integer", example=28),
     *                 @OA\Property(property="gender", type="string", enum={"male","female","other","prefer_not_to_say"}, example="male"),
     *                 @OA\Property(property="avatar", type="string", format="binary", nullable=true, description="Optional profile picture")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=200, description="OTP sent successfully"),
     *     @OA\Response(response=409, description="Account already exists"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function register(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'email' => ['nullable', 'email', 'required_without_all:phone_number'],
            'phone_number' => ['nullable', 'string', 'required_without_all:email'],
            'otp_channel' => ['nullable', Rule::in(self::OTP_CHANNELS)],
            'name' => ['required', 'string', 'max:255'],
            'age' => ['required', 'integer', 'min:1', 'max:120'],
            'gender' => ['required', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ])->validate();

        $email = $data['email'] ?? null;
        $phoneNumber = $data['phone_number'] ?? null;
        $requestedChannel = $data['otp_channel'] ?? null;

        $this->validateChannelChoice($email, $phoneNumber, $requestedChannel);

        if ($this->findUser($email, $phoneNumber)) {
            return response()->json(['message' => 'Account already exists. Please login.'], 409);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $email,
            'phone_number' => $phoneNumber,
            'age' => $data['age'],
            'gender' => $data['gender'],
            'avatar_url' => $this->uploadAvatar($request),
            'role' => 'User',
            'is_verified' => false,
        ]);

        return $this->sendOtpResponse($user, $requestedChannel);
    }

    /**
     * @OA\Post(
     *     path="/auth/verify-otp",
     *     tags={"Auth"},
     *     summary="Verify OTP and receive JWT token",
     *     description="Validates the OTP sent via login or register. Returns a JWT bearer token on success.",
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"otp_code"},
     *             @OA\Property(property="email", type="string", format="email", example="user@example.com", nullable=true),
     *             @OA\Property(property="phone_number", type="string", example="+963911000000", nullable=true),
     *             @OA\Property(property="otp_code", type="string", example="123456"),
     *             @OA\Property(property="otp_channel", type="string", enum={"Email","WhatsApp"}, nullable=true)
     *         )
     *     ),
     *     @OA\Response(response=200, description="JWT token issued"),
     *     @OA\Response(response=404, description="User not found"),
     *     @OA\Response(response=422, description="Invalid or expired OTP")
     * )
     */
    public function verifyOTP(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'required_without_all:phone_number'],
            'phone_number' => ['nullable', 'string', 'required_without_all:email'],
            'otp_code' => ['required', 'string', 'digits_between:4,6'],
        ]);

        $email = $data['email'] ?? null;
        $phoneNumber = $data['phone_number'] ?? null;

        $user = $this->findUser($email, $phoneNumber, true);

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
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    /**
     * @OA\Get(
     *     path="/auth/me",
     *     tags={"Auth"},
     *     summary="Get authenticated user",
     *     description="Returns the current user's profile along with their travel preferences.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(response=200, description="User profile and preferences"),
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
                ...$this->userPayload($user),
                'preferences' => $user->preferences,
            ],
        ]);
    }

    private function validateContactRequest(Request $request): array
    {
        return Validator::make($request->all(), [
            'email' => ['nullable', 'email', 'required_without_all:phone_number'],
            'phone_number' => ['nullable', 'string', 'required_without_all:email'],
            'otp_channel' => ['nullable', Rule::in(self::OTP_CHANNELS)],
        ])->validate();
    }

    private function validateChannelChoice(?string $email, ?string $phoneNumber, ?string $requestedChannel): void
    {
        if ($email && $phoneNumber && ! $requestedChannel) {
            throw ValidationException::withMessages([
                'otp_channel' => 'The otp_channel field is required when both email and phone_number are provided.',
            ]);
        }

        if ($requestedChannel === 'Email' && empty($email)) {
            throw ValidationException::withMessages([
                'otp_channel' => 'Email OTP requires an email address.',
            ]);
        }

        if ($requestedChannel === 'WhatsApp' && empty($phoneNumber)) {
            throw ValidationException::withMessages([
                'otp_channel' => 'WhatsApp OTP requires a phone number.',
            ]);
        }
    }

    private function sendOtpResponse(User $user, ?string $requestedChannel): JsonResponse
    {
        $tokenMeta = $this->otpService->createAndSend($user, $requestedChannel);

        return response()->json([
            'message' => 'OTP sent successfully.',
            'user_id' => $user->id,
            'channel' => $tokenMeta['channel'],
            'expires_at' => $tokenMeta['expires_at'],
        ]);
    }

    private function findUser(?string $email, ?string $phoneNumber, bool $strictWhenBothProvided = false): ?User
    {
        if ($email && $phoneNumber && $strictWhenBothProvided) {
            return User::query()
                ->where('email', $email)
                ->where('phone_number', $phoneNumber)
                ->first();
        }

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

    public function refresh(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'token' => auth()->refresh(),
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60,
        ]);
    }

    public function logout(): JsonResponse
    {
        auth()->logout();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'age' => $user->age,
            'gender' => $user->gender,
            'avatar_url' => $user->avatar_url,
            'role' => $user->role,
            'is_verified' => (bool) $user->is_verified,
        ];
    }

    private function uploadAvatar(Request $request): ?string
    {
        if (! $request->hasFile('avatar')) {
            return null;
        }

        return $this->imageUploadService->upload(
            $request->file('avatar'),
            'users/avatars',
            null,
            'avatar'
        );
    }
}
