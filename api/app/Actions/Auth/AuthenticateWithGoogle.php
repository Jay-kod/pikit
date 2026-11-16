<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Auth\GoogleAuthService;

class AuthenticateWithGoogle
{
    public function __construct(
        protected GoogleAuthService $googleAuthService
    ) {}

    /**
     * Authenticate or register a user with their Google ID token.
     *
     * @return array{user: User, token: string, is_profile_complete: bool}
     */
    public function execute(string $idToken, ?string $deviceName = 'mobile'): array
    {
        $payload = $this->googleAuthService->verifyIdToken($idToken);

        $googleId = $payload['sub'];
        $email = $payload['email'];
        $name = $payload['name'] ?? explode('@', $email)[0];
        $avatarUrl = $payload['picture'] ?? null;

        // Find or create strictly by google_id
        $user = User::query()->where('google_id', $googleId)->first();

        if (! $user) {
            $user = new User([
                'google_id' => $googleId,
                'email' => $email,
                'name' => $name,
                'avatar_url' => $avatarUrl,
            ]);
            $user->role = UserRole::CUSTOMER;
            $user->status = UserStatus::ACTIVE;
            $user->save();
        } else {
            // Update profile data from Google if updated
            $user->update([
                'name' => $name,
                'avatar_url' => $avatarUrl,
            ]);
        }

        // Issue Sanctum personal access token
        $token = $user->createToken($deviceName ?? 'mobile')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'is_profile_complete' => $user->profile_completed_at !== null,
        ];
    }
}
