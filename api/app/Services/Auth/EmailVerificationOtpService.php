<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\EmailVerificationOtpNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

class EmailVerificationOtpService
{
    private const int CHALLENGE_TTL_MINUTES = 15;

    private const int OTP_TTL_MINUTES = 10;

    private const int RESEND_COOLDOWN_SECONDS = 30;

    private const int MAX_ATTEMPTS = 5;

    /**
     * @return array<string, mixed>
     */
    public function createChallenge(User $user, string $deviceName = 'web'): array
    {
        $verificationToken = Str::random(64);
        $expiresAt = now()->addMinutes(self::CHALLENGE_TTL_MINUTES);

        Cache::put($this->cacheKey($verificationToken), [
            'user_id' => $user->id,
            'device_name' => trim($deviceName) !== '' ? trim($deviceName) : 'web',
            'code_hash' => null,
            'otp_expires_at' => null,
            'attempts' => 0,
            'last_sent_at' => null,
        ], $expiresAt);

        $isRider = $user->role === UserRole::RIDER || $user->riderProfile()->exists();

        return [
            'requires_email_verification' => true,
            'verification_token' => $verificationToken,
            'email' => $user->email,
            'masked_email' => $this->maskEmail((string) $user->email),
            'role' => $user->role->value,
            'is_rider' => $isRider,
            'otp_length' => 6,
            'expires_in_seconds' => self::CHALLENGE_TTL_MINUTES * 60,
            'message' => 'Credentials verified. Start verification to send a 6-digit code to your email.',
        ];
    }

    /**
     * @return array{message: string, otp_sent: bool, masked_email: string, expires_in_seconds: int, resend_available_in: int}
     */
    public function sendOtp(string $verificationToken): array
    {
        $key = $this->cacheKey($verificationToken);
        $challenge = Cache::get($key);

        if (! is_array($challenge) || ! isset($challenge['user_id'])) {
            throw ValidationException::withMessages([
                'verification_token' => ['Your verification session has expired. Please sign in again.'],
            ]);
        }

        $user = $this->resolveEligibleUser((int) $challenge['user_id']);
        $lastSentAt = isset($challenge['last_sent_at']) ? (int) $challenge['last_sent_at'] : null;

        if ($lastSentAt !== null) {
            $elapsed = now()->timestamp - $lastSentAt;
            if ($elapsed < self::RESEND_COOLDOWN_SECONDS) {
                $waitSeconds = self::RESEND_COOLDOWN_SECONDS - $elapsed;
                throw ValidationException::withMessages([
                    'verification_token' => ["Please wait {$waitSeconds} seconds before requesting another code."],
                ]);
            }
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            $user->notify(new EmailVerificationOtpNotification($code, self::OTP_TTL_MINUTES));
        } catch (Throwable $exception) {
            Log::error('Email verification OTP delivery failed.', [
                'user_id' => $user->id,
                'masked_email' => $this->maskEmail((string) $user->email),
                'error' => $exception->getMessage(),
            ]);

            $role = $user->role;
            $roleValue = is_object($role) && property_exists($role, 'value')
                ? (string) $role->value
                : (is_string($role) ? $role : null);

            app(\App\Services\Admin\IncidentTrackerService::class)->record([
                'component' => 'brevo-email',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'backend',
                'endpoint' => 'POST /api/v1/auth/email-verification/send',
                'http_status' => 503,
                'user_id' => $user->id,
                'user_role' => $roleValue,
                'summary' => 'OTP email delivery failed: '.substr($exception->getMessage(), 0, 180),
                'resolution_hint' => 'Verify Brevo API/SMTP credentials and add your hosting outbound IP in Brevo Security > Authorized IPs.',
                'fingerprint_key' => 'brevo_otp_delivery_failed',
                'context' => [
                    'masked_email' => $this->maskEmail((string) $user->email),
                ],
            ]);

            throw new ServiceUnavailableHttpException(
                null,
                'We could not send your verification code right now because our email service is temporarily unavailable. Please try again in a moment or contact support.',
                $exception,
            );
        }

        $challenge['code_hash'] = Hash::make($code);
        $challenge['otp_expires_at'] = now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp;
        $challenge['attempts'] = 0;
        $challenge['last_sent_at'] = now()->timestamp;

        Cache::put($key, $challenge, now()->addMinutes(self::CHALLENGE_TTL_MINUTES));

        return [
            'message' => 'A 6-digit verification code has been sent to '.$this->maskEmail((string) $user->email).'.',
            'otp_sent' => true,
            'masked_email' => $this->maskEmail((string) $user->email),
            'expires_in_seconds' => self::OTP_TTL_MINUTES * 60,
            'resend_available_in' => self::RESEND_COOLDOWN_SECONDS,
        ];
    }

    /**
     * @return array{verified: bool, message: string, token: string, user: User, is_profile_complete: bool}
     */
    public function verifyOtp(string $verificationToken, string $code): array
    {
        $key = $this->cacheKey($verificationToken);
        $challenge = Cache::get($key);

        if (! is_array($challenge) || ! isset($challenge['user_id'])) {
            throw ValidationException::withMessages([
                'code' => ['Your verification session has expired. Please sign in again.'],
            ]);
        }

        $user = $this->resolveEligibleUser((int) $challenge['user_id']);
        $codeHash = $challenge['code_hash'] ?? null;
        $otpExpiresAt = isset($challenge['otp_expires_at']) ? (int) $challenge['otp_expires_at'] : null;

        if (! is_string($codeHash) || $codeHash === '' || $otpExpiresAt === null) {
            throw ValidationException::withMessages([
                'code' => ['Start verification to send a 6-digit code to your email first.'],
            ]);
        }

        if (now()->timestamp > $otpExpiresAt) {
            throw ValidationException::withMessages([
                'code' => ['This verification code has expired. Request a new code to continue.'],
            ]);
        }

        $attempts = (int) ($challenge['attempts'] ?? 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'code' => ['Too many incorrect attempts. Request a new code to continue.'],
            ]);
        }

        if (! Hash::check(trim($code), $codeHash)) {
            $attempts++;
            $challenge['attempts'] = $attempts;
            if ($attempts >= self::MAX_ATTEMPTS) {
                $challenge['code_hash'] = null;
                $challenge['otp_expires_at'] = null;
            }
            Cache::put($key, $challenge, now()->addMinutes(self::CHALLENGE_TTL_MINUTES));

            throw ValidationException::withMessages([
                'code' => [$attempts >= self::MAX_ATTEMPTS
                    ? 'Too many incorrect attempts. Request a new code to continue.'
                    : 'Incorrect verification code. Please try again.'],
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        Cache::forget($key);

        $deviceName = is_string($challenge['device_name'] ?? null) && $challenge['device_name'] !== ''
            ? $challenge['device_name']
            : 'web';
        $freshUser = $user->fresh();

        return [
            'verified' => true,
            'message' => 'Your email has been verified.',
            'token' => $freshUser->createToken($deviceName)->plainTextToken,
            'user' => $freshUser,
            'is_profile_complete' => $freshUser->profile_completed_at !== null,
        ];
    }

    private function resolveEligibleUser(int $userId): User
    {
        $user = User::query()->find($userId);

        if (! $user || ! in_array($user->role, [UserRole::CUSTOMER, UserRole::RIDER], true)) {
            throw ValidationException::withMessages([
                'verification_token' => ['Your verification session is no longer valid. Please sign in again.'],
            ]);
        }

        if ($user->status !== UserStatus::ACTIVE) {
            throw new AuthorizationException('This account is suspended. Contact support to restore access.');
        }

        return $user;
    }

    private function cacheKey(string $verificationToken): string
    {
        return 'email_verification_challenge:'.hash('sha256', $verificationToken);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }

        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        $masked = $visible.str_repeat('*', max(2, mb_strlen($local) - mb_strlen($visible)));

        return "{$masked}@{$domain}";
    }
}
