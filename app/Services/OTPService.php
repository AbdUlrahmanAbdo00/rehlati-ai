<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OTPService
{
    public function generateOtpCode(int $length = 6): string
    {
        $length = max(4, min(6, $length));
        $minimum = 10 ** ($length - 1);
        $maximum = (10 ** $length) - 1;

        return (string) random_int($minimum, $maximum);
    }

    public function createAndSend(User $user): array
    {
        $channel = $this->resolveChannel($user);
        $otpCode = $this->generateOtpCode();
        $expiresAt = Carbon::now()->addMinutes(5);

        DB::table('verification_tokens')->insert([
            'user_id' => $user->id,
            'otp_code' => $otpCode,
            'channel' => $channel,
            'expires_at' => $expiresAt,
            'is_used' => false,
        ]);

        $this->sendStub($user, $otpCode, $channel, $expiresAt);

        return [
            'channel' => $channel,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    private function resolveChannel(User $user): string
    {
        return !empty($user->email) ? 'Email' : 'WhatsApp';
    }

    private function sendStub(User $user, string $otpCode, string $channel, Carbon $expiresAt): void
    {
        if ($channel === 'Email') {
            logger()->info('OTP email dispatched.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'otp_code' => $otpCode,
                'expires_at' => $expiresAt->toDateTimeString(),
            ]);

            return;
        }

        logger()->info('OTP WhatsApp message dispatched.', [
            'user_id' => $user->id,
            'phone_number' => $user->phone_number,
            'otp_code' => $otpCode,
            'expires_at' => $expiresAt->toDateTimeString(),
        ]);
    }
}