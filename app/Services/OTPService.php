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

    public function createAndSend(User $user, ?string $preferredChannel = null): array
    {
        $channel   = $this->resolveChannel($user, $preferredChannel);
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
        if (app()->environment('testing')) {
            return;
        }

        if (! config('services.resend.key')) {
            Log::warning('Resend email skipped because services.resend.key is missing.', [
                'user_id' => $user->id,
            ]);

            return;
        }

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
        if (app()->environment('testing')) {
            return;
        }

        $instance = config('services.ultramsg.instance');
        $token    = config('services.ultramsg.token');

        if (! $instance || ! $token) {
            Log::warning('UltraMsg WhatsApp send skipped because configuration is missing.', [
                'phone' => $phone,
            ]);

            return;
        }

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

    private function resolveChannel(User $user, ?string $preferredChannel = null): string
    {
        if ($preferredChannel === 'Email') {
            return 'Email';
        }

        if ($preferredChannel === 'WhatsApp') {
            return 'WhatsApp';
        }

        return ! empty($user->email) ? 'Email' : 'WhatsApp';
    }
}
