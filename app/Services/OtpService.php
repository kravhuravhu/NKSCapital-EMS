<?php

namespace App\Services;

use App\Models\LoginOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OtpService
{
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    /**
     * Issue a new OTP for a user. Invalidates any previous unconsumed OTPs
     * for the same user and purpose.
     *
     * @return array{challenge_token: string, expires_at: \Carbon\Carbon}
     */
    public function issue(User $user, string $purpose = 'login', ?string $context = null): array
    {
        LoginOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $challengeToken = Str::random(64);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        LoginOtp::create([
            'user_id' => $user->id,
            'challenge_token' => $challengeToken,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'max_attempts' => self::MAX_ATTEMPTS,
            'purpose' => $purpose,
            'expires_at' => $expiresAt,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        $this->sendByEmail($user, $code, $purpose, $context);

        return ['challenge_token' => $challengeToken, 'expires_at' => $expiresAt];
    }

    /**
     * Verify a code against a challenge. Returns the user on success.
     * Consumes the challenge on success.
     *
     * @throws \RuntimeException
     */
    public function verify(string $challengeToken, string $code): User
    {
        $otp = LoginOtp::where('challenge_token', $challengeToken)->first();

        if (!$otp) {
            throw new \RuntimeException('Invalid or expired code.');
        }

        if ($otp->isConsumed()) {
            throw new \RuntimeException('This code has already been used.');
        }

        if ($otp->isExpired()) {
            throw new \RuntimeException('This code has expired.');
        }

        if ($otp->isExhausted()) {
            throw new \RuntimeException('Too many attempts. Please request a new code.');
        }

        $otp->increment('attempts');

        if (!Hash::check($code, $otp->code_hash)) {
            throw new \RuntimeException('Incorrect code.');
        }

        $otp->consumed_at = now();
        $otp->save();

        return $otp->user;
    }

    /**
     * Invalidate all unconsumed OTPs for a user (used on disable or logout-everywhere).
     */
    public function invalidateAll(User $user): void
    {
        LoginOtp::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    protected function sendByEmail(User $user, string $code, string $purpose, ?string $context = null): void
    {
        [$subject, $intro] = match ($context) {
            '2fa_enable' => [
                'NKS Capital: verify your email to enable 2FA',
                "Use the code below to verify your email and enable two-factor authentication.",
            ],
            'l2_approval' => [
                'NKS Capital: your L2 approval verification code',
                "Use the code below to confirm your L2 timesheet approval.",
            ],
            default => [
                $purpose === 'login' ? 'NKS Capital: your sign-in code' : 'NKS Capital: your verification code',
                "Use the code below to verify it is you.",
            ],
        };

        try {
            Mail::to($user->email)->send(new \App\Mail\BrandedMail(
                mailSubject: $subject,
                heading: 'Your verification code',
                paragraphs: [
                    $intro,
                    'Enter this code to continue. It expires in ' . self::TTL_MINUTES . ' minutes and can only be used once.',
                ],
                greeting: 'Hi ' . ($user->first_name ?: 'there') . ',',
                code: (string) $code,
                footnote: 'If you did not request this code, someone may know your password. Please change it immediately and contact your administrator.',
                tone: 'info',
                preheader: 'Your NKS Capital verification code',
            ));
        } catch (\Throwable $e) {
            Log::error('OTP email send failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}