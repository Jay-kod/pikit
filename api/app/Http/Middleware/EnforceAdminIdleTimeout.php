<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\Security\SessionTimeoutService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceAdminIdleTimeout
{
    public function __construct(
        private readonly SessionTimeoutService $timeouts,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $timeoutSeconds = $this->timeouts->forRole(UserRole::ADMIN) * 60;
        $now = now()->timestamp;
        $lastActive = $request->session()->get('admin_last_activity_at');

        if ($lastActive !== null && ($now - (int) $lastActive) > $timeoutSeconds) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->is('admin/api/*')) {
                return response()->json([
                    'message' => 'Your admin session expired due to inactivity. Please sign in again.',
                    'code' => 'session_timeout',
                ], Response::HTTP_UNAUTHORIZED);
            }

            return redirect()->route('admin.login', ['timeout' => 1]);
        }

        if ($request->header('X-Pikit-Background-Poll') !== '1' || $lastActive === null) {
            $request->session()->put('admin_last_activity_at', $now);
        }

        return $next($request);
    }
}
