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
}