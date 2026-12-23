<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Auth\EmailVerificationOtpService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateCustomerWithPassword
{
    public function __construct(
        private readonly EmailVerificationOtpService $otpService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(string $email, string $password, ?string $deviceName = 'web', ?string $accountType = null): array
    {
        $user = User::query()->where('email', strtolower(trim($email)))->first();

        if (
            ! $user
            || ! in_array($user->role, [UserRole::CUSTOMER, UserRole::RIDER], true)
            || ! is_string($user->password)
            || ! Hash::check($password, $user->password)
        ) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->status !== UserStatus::ACTIVE) {
            throw new AuthorizationException('This account is suspended. Contact support to restore access.');
        }

        $isRiderAccount = $user->role === UserRole::RIDER || $user->riderProfile()->exists();

        if ($accountType === 'rider' && ! $isRiderAccount) {
            throw ValidationException::withMessages([
                'email' => ['This account is not a rider account. Switch to the Customer tab to sign in.'],
            ]);
        }

        if ($accountType === 'customer' && $isRiderAccount) {
            throw ValidationException::withMessages([
                'email' => ['This is a rider account. Switch to the Rider tab to sign in.'],
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            return $this->otpService->createChallenge($user, $deviceName ?? 'web');
        }

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName ?? 'web')->plainTextToken,
            'is_profile_complete' => $user->profile_completed_at !== null,
        ];
    }
}
