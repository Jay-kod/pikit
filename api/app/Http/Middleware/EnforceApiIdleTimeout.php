<?php

namespace App\Http\Middleware;

use App\Services\Security\SessionTimeoutService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnforceApiIdleTimeout
{
    public function __construct(
        private readonly SessionTimeoutService $timeouts,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        // TransientToken (used by Sanctum::actingAs in tests) has no persistent ID or delete lifecycle.
        if (! $user || ! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $timeoutMinutes = $this->timeouts->forUser($user);
        $timeoutSeconds = $timeoutMinutes * 60;
        $cacheKey = "pikit:api_token_last_active:{$token->id}";
        $now = now()->timestamp;

        $lastActive = Cache::get($cacheKey);
        if ($lastActive === null && $token->created_at !== null) {
            $lastActive = $token->created_at->timestamp;
        }

        if ($lastActive !== null && ($now - (int) $lastActive) > $timeoutSeconds) {
            Cache::forget($cacheKey);
            $token->delete();

            return response()->json([
                'message' => 'Your session expired due to inactivity. Please sign in again.',
                'code' => 'session_timeout',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($request->header('X-Pikit-Background-Poll') !== '1' || $lastActive === null) {
            Cache::put($cacheKey, $now, $timeoutSeconds + 600);
        }

        return $next($request);
    }
}
