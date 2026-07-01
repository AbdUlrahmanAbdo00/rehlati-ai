<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Resend;

class OTPService
{
    public function generateOtpCode(int $length = 6): string
    {
        $length = max(4, min(6, $length));

        return (string) random_int(10 ** ($length - 1), (10 ** $length) - 1);
    }

    public function createAndSend(User $user): array
    {
        $channel   = $this->resolveChannel($user);
        $otpCode   = $this->generateOtpCode();
        $expiresAt = Carbon::now()->addMinutes(5);

        DB::table('verification_tokens')->insert([
            'user_id'    => $user->id,
            'otp_code'   => $otpCode,
            'channel'    => $channel,
            'expires_at' => $expiresAt,
            'is_used'    => false,
        ]);

        $channel === 'Email'
            ? $this->sendEmail($user, $otpCode, $expiresAt)
            : $this->sendWhatsApp($user->phone_number, $otpCode, $expiresAt);

        return [
            'channel'    => $channel,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    // ── Email ──────────────────────────────────────────────────────────────

    private function sendEmail(User $user, string $otpCode, Carbon $expiresAt): void
    {
        $resend = Resend::client(config('services.resend.key'));

        $resend->emails->send([
            'from'    => config('mail.from.address'),
            'to'      => $user->email,
            'subject' => 'رمز التحقق — رحلاتي',
            'html'    => view('mail.otp-html', [
                'otpCode'   => $otpCode,
                'expiresAt' => $expiresAt,
            ])->render(),
        ]);
    }

    // ── WhatsApp via UltraMsg ──────────────────────────────────────────────

    private function sendWhatsApp(string $phone, string $otpCode, Carbon $expiresAt): void
    {
        $instance = config('services.ultramsg.instance');
        $token    = config('services.ultramsg.token');

        $body = "رمز التحقق في تطبيق رحلاتي: *{$otpCode}*\n"
              . "ينتهي الرمز في {$expiresAt->format('H:i')}.\n"
              . "لا تشارك الرمز مع أحد.";

        $response = Http::asForm()->post(
            "https://api.ultramsg.com/{$instance}/messages/chat",
            [
                'token' => $token,
                'to'    => $phone,
                'body'  => $body,
            ]
        );

        if (! $response->successful()) {
            Log::error('UltraMsg WhatsApp send failed', [
                'phone'  => $phone,
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
        }
    }

    private function resolveChannel(User $user): string
    {
        return ! empty($user->email) ? 'Email' : 'WhatsApp';
    }
}
