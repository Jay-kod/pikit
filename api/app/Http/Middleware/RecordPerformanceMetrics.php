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
