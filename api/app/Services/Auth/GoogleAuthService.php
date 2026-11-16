<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class GoogleAuthService
{
    /**
     * Valid Google token issuers.
     */
    protected const VALID_ISSUERS = [
        'accounts.google.com',
        'https://accounts.google.com',
    ];

    /**
     * Verify Google ID token and return verified payload.
     *
     * @throws ValidationException
     */
    public function verifyIdToken(string $idToken): array
    {
        $response = Http::get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $idToken,
        ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'id_token' => ['The provided Google ID token is invalid or expired.'],
            ]);
        }

        $payload = $response->json();

        // 1. Verify issuer
        $iss = $payload['iss'] ?? '';
        if (! in_array($iss, self::VALID_ISSUERS, true)) {
            throw ValidationException::withMessages([
                'id_token' => ['Invalid token issuer.'],
            ]);
        }

        // 2. Verify audience if configured
        $aud = $payload['aud'] ?? '';
        $allowedAudiences = array_filter([
            config('services.google.client_id_web'),
            config('services.google.client_id_android'),
            config('services.google.client_id_ios'),
        ]);

        if (! empty($allowedAudiences) && ! in_array($aud, $allowedAudiences, true)) {
            throw ValidationException::withMessages([
                'id_token' => ['The token audience does not match this application.'],
            ]);
        }

        // 3. Verify expiration
        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp < time()) {
            throw ValidationException::withMessages([
                'id_token' => ['The Google ID token has expired.'],
            ]);
        }

        // 4. Verify email is verified
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $emailVerified) {
            throw ValidationException::withMessages([
                'id_token' => ['The Google account email is not verified.'],
            ]);
        }

        // 5. Must contain Google's unique subject identifier (google_id)
        if (empty($payload['sub'])) {
            throw ValidationException::withMessages([
                'id_token' => ['Invalid Google user identifier.'],
            ]);
        }

        return $payload;
    }
}
