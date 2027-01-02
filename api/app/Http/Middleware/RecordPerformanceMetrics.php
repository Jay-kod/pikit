<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class RecordPerformanceMetrics
{
    public const BUCKET_PREFIX = 'pikit:perf:min:';

    public const SLOW_ROUTES_KEY = 'pikit:perf:slow_routes';

    public const SLOW_THRESHOLD_MS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        $response = $next($request);

        try {
            $elapsedMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $status = $response->getStatusCode();

            if ($status >= 500 && ! str_contains($request->path(), 'telemetry/client-events')) {
                $path = '/'.ltrim($request->path(), '/');
                $component = match (true) {
                    str_contains($path, 'paystack') || str_contains($path, 'payment') => 'paystack',
                    str_contains($path, 'email') || str_contains($path, 'otp') => 'brevo-email',
                    str_contains($path, 'route') || str_contains($path, 'map') => 'google-routes',
                    default => 'api-runtime',
                };
                $user = $request->user() ?? $request->user('sanctum');
                $role = $user?->role;
                $roleValue = is_object($role) && property_exists($role, 'value')
                    ? (string) $role->value
                    : (is_string($role) ? $role : null);

                app(\App\Services\Admin\IncidentTrackerService::class)->record([
                    'component' => $component,
                    'category' => 'api_error',
                    'severity' => 'critical',
                    'source' => 'backend',
                    'endpoint' => $request->method().' '.$path,
                    'http_status' => $status,
                    'user_id' => $user?->id,
                    'user_role' => $roleValue,
                    'summary' => "HTTP {$status} returned for {$request->method()} {$path}.",
                    'resolution_hint' => $status === 503
                        ? 'A dependent service returned 503 Unavailable. Check System health components and integration status.'
                        : 'Inspect storage/logs/laravel.log and reproduce this endpoint to fix the server exception.',
                    'fingerprint_key' => "http_{$status}_{$request->method()}_{$path}",
                    'context' => [
                        'elapsed_ms' => $elapsedMs,
                    ],
                ]);
            }
            $bucketKey = self::BUCKET_PREFIX.now()->format('YmdHi');

            $bucket = Cache::get($bucketKey, [
                'count' => 0,
                'error_4xx' => 0,
                'error_5xx' => 0,
                'samples' => [],
            ]);

            $bucket['count'] = (int) ($bucket['count'] ?? 0) + 1;
            if ($status >= 500) {
                $bucket['error_5xx'] = (int) ($bucket['error_5xx'] ?? 0) + 1;
            } elseif ($status >= 400) {
                $bucket['error_4xx'] = (int) ($bucket['error_4xx'] ?? 0) + 1;
            }

            $samples = is_array($bucket['samples'] ?? null) ? $bucket['samples'] : [];
            if (count($samples) < 200) {
                $samples[] = $elapsedMs;
            } else {
                $samples[$bucket['count'] % 200] = $elapsedMs;
            }
            $bucket['samples'] = $samples;

            Cache::put($bucketKey, $bucket, now()->addMinutes(20));

            if ($elapsedMs >= self::SLOW_THRESHOLD_MS) {
                $routeLabel = $request->route()?->getName()
                    ?: ($request->method().' /'.ltrim($request->path(), '/'));
                $slowRoutes = Cache::get(self::SLOW_ROUTES_KEY, []);
                $entry = $slowRoutes[$routeLabel] ?? [
                    'route' => $routeLabel,
                    'count' => 0,
                    'total_ms' => 0,
                    'max_ms' => 0,
                ];
                $entry['count']++;
                $entry['total_ms'] += $elapsedMs;
                $entry['max_ms'] = max($entry['max_ms'], $elapsedMs);
                $slowRoutes[$routeLabel] = $entry;

                if (count($slowRoutes) > 25) {
                    uasort($slowRoutes, fn (array $a, array $b): int => $b['max_ms'] <=> $a['max_ms']);
                    $slowRoutes = array_slice($slowRoutes, 0, 25, true);
                }

                Cache::put(self::SLOW_ROUTES_KEY, $slowRoutes, now()->addMinutes(60));
            }
        } catch (\Throwable) {
            // Never let metrics telemetry disrupt live requests.
        }

        return $response;
    }
}
