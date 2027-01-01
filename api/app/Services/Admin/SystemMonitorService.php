<?php

namespace App\Services\Admin;

use App\Http\Middleware\RecordPerformanceMetrics;
use App\Models\User;
use App\Services\AppContentService;
use App\Services\Security\SessionTimeoutService;
use App\Support\AndroidApkRelease;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class SystemMonitorService
{
    public function __construct(
        private readonly SessionTimeoutService $sessionTimeouts,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $disk = $this->collectDiskMetrics();
        $memory = $this->collectMemoryMetrics();
        $database = $this->collectDatabaseMetrics();
        $performance = $this->collectPerformanceMetrics();
        $runtime = $this->collectRuntimeMetrics();

        return [
            'overall_status' => $this->deriveOverallStatus($disk, $memory, $database, $performance, $runtime),
            'collected_at' => now()->toIso8601String(),
            'host' => $this->collectHostMetrics(),
            'disk' => $disk,
            'memory' => $memory,
            'database' => $database,
            'performance' => $performance,
            'runtime' => $runtime,
        ];
    }

    /**
     * @return array{message: string, details: array<string, mixed>, snapshot: array<string, mixed>}
     */
    public function runMaintenance(string $action, User $actor): array
    {
        $details = match ($action) {
            'prune-stale-tokens' => $this->pruneStaleTokens(),
            'clear-app-cache' => $this->clearAppCaches(),
            'trim-logs' => $this->trimLogs(),
            default => throw new \InvalidArgumentException("Unsupported maintenance action: {$action}"),
        };

        $this->auditLogger->record(
            $actor,
            "system_monitor.maintenance.{$action}",
            $actor,
            null,
            $details,
        );

        return [
            'message' => $details['message'],
            'details' => $details,
            'snapshot' => $this->snapshot(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectHostMetrics(): array
    {
        $uptimeSeconds = null;
        if (@is_readable('/proc/uptime')) {
            $raw = @file_get_contents('/proc/uptime');
            if ($raw !== false) {
                $parts = preg_split('/\s+/', trim($raw));
                if (isset($parts[0]) && is_numeric($parts[0])) {
                    $uptimeSeconds = (int) floor((float) $parts[0]);
                }
            }
        }

        $loadAverage = null;
        if (function_exists('sys_getloadavg')) {
            $loads = @sys_getloadavg();
            if (is_array($loads) && count($loads) >= 3) {
                $loadAverage = [
                    round((float) $loads[0], 2),
                    round((float) $loads[1], 2),
                    round((float) $loads[2], 2),
                ];
            }
        }

        $cpuCores = null;
        if (@is_readable('/proc/cpuinfo')) {
            $cpuInfo = @file_get_contents('/proc/cpuinfo');
            if ($cpuInfo !== false) {
                $matches = preg_match_all('/^processor\s*:/m', $cpuInfo);
                if ($matches > 0) {
                    $cpuCores = $matches;
                }
            }
        }

        return [
            'hostname' => gethostname() ?: 'unknown',
            'os' => PHP_OS_FAMILY.' ('.php_uname('s').' '.php_uname('r').')',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'timezone' => config('app.timezone', 'UTC'),
            'uptime_seconds' => $uptimeSeconds,
            'cpu_cores' => $cpuCores,
            'load_average' => $loadAverage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectDiskMetrics(): array
    {
        $targetPath = base_path();
        $totalBytes = @disk_total_space($targetPath);
        $freeBytes = @disk_free_space($targetPath);

        $total = is_numeric($totalBytes) && $totalBytes > 0 ? (float) $totalBytes : 0.0;
        $free = is_numeric($freeBytes) && $freeBytes >= 0 ? (float) $freeBytes : 0.0;
        $used = max(0.0, $total - $free);
        $usedPercent = $total > 0 ? round(($used / $total) * 100, 1) : null;

        $apkRelease = AndroidApkRelease::resolve();
        $apkStats = $apkRelease !== null
            ? ['bytes' => $apkRelease['size_bytes'], 'file_count' => 1]
            : ['bytes' => 0, 'file_count' => 0];

        $breakdown = [
            ['key' => 'logs', 'label' => 'Application logs', ...$this->directoryStats(storage_path('logs'))],
            ['key' => 'private_storage', 'label' => 'Private uploads & KYC docs', ...$this->directoryStats(storage_path('app/private'))],
            ['key' => 'public_storage', 'label' => 'Public storage assets', ...$this->directoryStats(storage_path('app/public'))],
            ['key' => 'apk_download', 'label' => 'Android APK bundle', ...$apkStats],
            ['key' => 'framework_cache', 'label' => 'Framework views & cache', ...$this->directoryStats(storage_path('framework'))],
        ];

        return [
            'path' => $targetPath,
            'total_bytes' => (int) $total,
            'free_bytes' => (int) $free,
            'used_bytes' => (int) $used,
            'used_percent' => $usedPercent,
            'status' => $this->thresholdStatus($usedPercent, 80.0, 90.0),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectMemoryMetrics(): array
    {
        $phpUsage = memory_get_usage(true);
        $phpPeak = memory_get_peak_usage(true);
        $phpLimit = $this->parseIniBytes((string) ini_get('memory_limit'));

        $systemTotal = null;
        $systemUsed = null;
        $systemAvailable = null;
        $source = 'php_only';

        // Cgroup v2 (Docker / Railway / modern Kubernetes)
        if (@is_readable('/sys/fs/cgroup/memory.current') && @is_readable('/sys/fs/cgroup/memory.max')) {
            $maxRaw = trim((string) @file_get_contents('/sys/fs/cgroup/memory.max'));
            $currentRaw = trim((string) @file_get_contents('/sys/fs/cgroup/memory.current'));
            if (is_numeric($maxRaw) && is_numeric($currentRaw) && (float) $maxRaw > 0) {
                $systemTotal = (int) $maxRaw;
                $systemUsed = (int) $currentRaw;
                $systemAvailable = max(0, $systemTotal - $systemUsed);
                $source = 'cgroup_v2';
            }
        }

        // Cgroup v1 fallback
        if ($systemTotal === null
            && @is_readable('/sys/fs/cgroup/memory/memory.usage_in_bytes')
            && @is_readable('/sys/fs/cgroup/memory/memory.limit_in_bytes')
        ) {
            $limitRaw = trim((string) @file_get_contents('/sys/fs/cgroup/memory/memory.limit_in_bytes'));
            $usageRaw = trim((string) @file_get_contents('/sys/fs/cgroup/memory/memory.usage_in_bytes'));
            if (is_numeric($limitRaw) && is_numeric($usageRaw)) {
                $limit = (float) $limitRaw;
                if ($limit > 0 && $limit < (1024 ** 5)) {
                    $systemTotal = (int) $limit;
                    $systemUsed = (int) $usageRaw;
                    $systemAvailable = max(0, $systemTotal - $systemUsed);
                    $source = 'cgroup_v1';
                }
            }
        }

        // Standard Linux VPS /proc/meminfo fallback
        if ($systemTotal === null && @is_readable('/proc/meminfo')) {
            $meminfo = @file_get_contents('/proc/meminfo');
            if ($meminfo !== false) {
                preg_match('/MemTotal:\s+(\d+)\s+kB/', $meminfo, $totalMatch);
                preg_match('/MemAvailable:\s+(\d+)\s+kB/', $meminfo, $availMatch);
                if (isset($totalMatch[1])) {
                    $systemTotal = (int) $totalMatch[1] * 1024;
                    $systemAvailable = isset($availMatch[1]) ? (int) $availMatch[1] * 1024 : null;
                    $systemUsed = $systemAvailable !== null ? max(0, $systemTotal - $systemAvailable) : null;
                    $source = 'proc_meminfo';
                }
            }
        }

        $usedPercent = null;
        if ($systemTotal !== null && $systemTotal > 0 && $systemUsed !== null) {
            $usedPercent = round(($systemUsed / $systemTotal) * 100, 1);
        } elseif ($phpLimit !== null && $phpLimit > 0) {
            $usedPercent = round(($phpUsage / $phpLimit) * 100, 1);
        }

        return [
            'php_usage_bytes' => $phpUsage,
            'php_peak_bytes' => $phpPeak,
            'php_limit_bytes' => $phpLimit,
            'system_total_bytes' => $systemTotal,
            'system_used_bytes' => $systemUsed,
            'system_available_bytes' => $systemAvailable,
            'system_used_percent' => $usedPercent,
            'source' => $source,
            'status' => $this->thresholdStatus($usedPercent, 80.0, 90.0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectDatabaseMetrics(): array
    {
        $driver = DB::getDriverName();
        $pingStart = hrtime(true);
        $connected = false;
        $version = null;
        $totalSizeBytes = 0;
        $tables = [];

        try {
            DB::select('SELECT 1');
            $connected = true;
            $pingMs = round((hrtime(true) - $pingStart) / 1_000_000, 2);

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $versionRow = DB::selectOne('SELECT VERSION() AS version');
                $version = $versionRow?->version ?? null;
                $rows = DB::select(
                    'SELECT table_name AS name, COALESCE(table_rows, 0) AS row_count, COALESCE(data_length + index_length, 0) AS size_bytes
                     FROM information_schema.tables
                     WHERE table_schema = DATABASE()
                     ORDER BY (data_length + index_length) DESC, table_name ASC
                     LIMIT 15'
                );
                foreach ($rows as $row) {
                    $size = (int) ($row->size_bytes ?? 0);
                    $tables[] = [
                        'name' => (string) $row->name,
                        'rows' => (int) ($row->row_count ?? 0),
                        'size_bytes' => $size,
                    ];
                }
                $sumRow = DB::selectOne(
                    'SELECT COALESCE(SUM(data_length + index_length), 0) AS total_bytes
                     FROM information_schema.tables
                     WHERE table_schema = DATABASE()'
                );
                $totalSizeBytes = (int) ($sumRow->total_bytes ?? 0);
            } elseif ($driver === 'sqlite') {
                $versionRow = DB::selectOne('SELECT sqlite_version() AS version');
                $version = $versionRow?->version ?? null;
                $dbPath = config('database.connections.'.config('database.default').'.database');
                if (is_string($dbPath) && $dbPath !== ':memory:' && is_file($dbPath)) {
                    $totalSizeBytes = (int) (@filesize($dbPath) ?: 0);
                }
                $tableRows = DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC");
                foreach (array_slice($tableRows, 0, 15) as $tableRow) {
                    $name = (string) $tableRow->name;
                    $safeName = str_replace('"', '""', $name);
                    $countRow = DB::selectOne("SELECT COUNT(*) AS aggregate FROM \"{$safeName}\"");
                    $tables[] = [
                        'name' => $name,
                        'rows' => (int) ($countRow->aggregate ?? 0),
                        'size_bytes' => null,
                    ];
                }
            }
        } catch (\Throwable $exception) {
            $pingMs = round((hrtime(true) - $pingStart) / 1_000_000, 2);

            return [
                'connected' => false,
                'driver' => $driver,
                'version' => null,
                'ping_ms' => $pingMs,
                'total_size_bytes' => 0,
                'tables' => [],
                'error' => $exception->getMessage(),
                'status' => 'critical',
            ];
        }

        return [
            'connected' => $connected,
            'driver' => $driver,
            'version' => $version,
            'ping_ms' => $pingMs,
            'total_size_bytes' => $totalSizeBytes,
            'tables' => $tables,
            'status' => $pingMs >= 150 ? 'warning' : 'healthy',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectPerformanceMetrics(): array
    {
        $windowMinutes = 15;
        $totalRequests = 0;
        $error4xx = 0;
        $error5xx = 0;
        $samples = [];

        for ($i = 0; $i < $windowMinutes; $i++) {
            $key = RecordPerformanceMetrics::BUCKET_PREFIX.now()->subMinutes($i)->format('YmdHi');
            $bucket = Cache::get($key);
            if (! is_array($bucket)) {
                continue;
            }
            $totalRequests += (int) ($bucket['count'] ?? 0);
            $error4xx += (int) ($bucket['error_4xx'] ?? 0);
            $error5xx += (int) ($bucket['error_5xx'] ?? 0);
            if (is_array($bucket['samples'] ?? null)) {
                foreach ($bucket['samples'] as $sample) {
                    $samples[] = (int) $sample;
                }
            }
        }

        sort($samples);
        $sampleCount = count($samples);
        $avgLatencyMs = $sampleCount > 0 ? round(array_sum($samples) / $sampleCount, 1) : 0.0;
        $p95LatencyMs = $sampleCount > 0
            ? (int) $samples[min($sampleCount - 1, (int) floor($sampleCount * 0.95))]
            : 0;

        $errorRatePercent = $totalRequests > 0
            ? round(($error5xx / $totalRequests) * 100, 2)
            : 0.0;

        $slowRoutes = array_values(Cache::get(RecordPerformanceMetrics::SLOW_ROUTES_KEY, []));
        usort($slowRoutes, fn (array $a, array $b): int => ($b['max_ms'] ?? 0) <=> ($a['max_ms'] ?? 0));
        $formattedSlowRoutes = array_map(fn (array $entry): array => [
            'route' => (string) ($entry['route'] ?? 'unknown'),
            'count' => (int) ($entry['count'] ?? 0),
            'max_ms' => (int) ($entry['max_ms'] ?? 0),
            'avg_ms' => ($entry['count'] ?? 0) > 0
                ? round(((int) ($entry['total_ms'] ?? 0)) / (int) $entry['count'], 1)
                : 0.0,
        ], array_slice($slowRoutes, 0, 10));

        return [
            'window_minutes' => $windowMinutes,
            'total_requests' => $totalRequests,
            'requests_per_minute' => round($totalRequests / $windowMinutes, 2),
            'avg_latency_ms' => $avgLatencyMs,
            'p95_latency_ms' => $p95LatencyMs,
            'error_4xx' => $error4xx,
            'error_5xx' => $error5xx,
            'error_rate_percent' => $errorRatePercent,
            'slow_routes' => $formattedSlowRoutes,
            'status' => $errorRatePercent >= 5.0 ? 'critical' : ($errorRatePercent >= 1.5 || $p95LatencyMs >= 1000 ? 'warning' : 'healthy'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectRuntimeMetrics(): array
    {
        $queueConnection = (string) config('queue.default', 'database');
        $queueTable = (string) config('queue.connections.database.table', 'queue_jobs');
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');

        $queuePendingJobs = null;
        $failedJobsCount = null;
        try {
            if (DB::getSchemaBuilder()->hasTable($queueTable)) {
                $queuePendingJobs = DB::table($queueTable)->count();
            }
            if (DB::getSchemaBuilder()->hasTable($failedTable)) {
                $failedJobsCount = DB::table($failedTable)->count();
            }
        } catch (\Throwable) {
            // Keep null when schema inspection fails.
        }

        $activeApiTokens15m = PersonalAccessToken::query()
            ->where('last_used_at', '>=', now()->subMinutes(15))
            ->count();
        $totalApiTokens = PersonalAccessToken::query()->count();
        $expiredApiTokens = PersonalAccessToken::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->count();

        $activeWebSessions = null;
        $sessionTable = (string) config('session.table', 'sessions');
        try {
            if (config('session.driver') === 'database' && DB::getSchemaBuilder()->hasTable($sessionTable)) {
                $activeWebSessions = DB::table($sessionTable)
                    ->where('last_activity', '>=', now()->subMinutes(15)->timestamp)
                    ->count();
            }
        } catch (\Throwable) {
            $activeWebSessions = null;
        }

        return [
            'cache_driver' => (string) config('cache.default', 'database'),
            'session_driver' => (string) config('session.driver', 'database'),
            'queue_connection' => $queueConnection,
            'queue_pending_jobs' => $queuePendingJobs,
            'failed_jobs_count' => $failedJobsCount,
            'active_api_tokens_15m' => $activeApiTokens15m,
            'total_api_tokens' => $totalApiTokens,
            'expired_api_tokens' => $expiredApiTokens,
            'active_web_sessions' => $activeWebSessions,
            'session_timeouts' => $this->sessionTimeouts->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $disk
     * @param  array<string, mixed>  $memory
     * @param  array<string, mixed>  $database
     * @param  array<string, mixed>  $performance
     * @param  array<string, mixed>  $runtime
     */
    private function deriveOverallStatus(
        array $disk,
        array $memory,
        array $database,
        array $performance,
        array $runtime,
    ): string {
        $statuses = [
            $disk['status'] ?? 'healthy',
            $memory['status'] ?? 'healthy',
            $database['status'] ?? 'healthy',
            $performance['status'] ?? 'healthy',
        ];

        if (in_array('critical', $statuses, true)) {
            return 'critical';
        }

        if (in_array('warning', $statuses, true) || ((int) ($runtime['failed_jobs_count'] ?? 0) > 0)) {
            return 'warning';
        }

        return 'healthy';
    }

    private function thresholdStatus(?float $percent, float $warnAt, float $criticalAt): string
    {
        if ($percent === null) {
            return 'healthy';
        }
        if ($percent >= $criticalAt) {
            return 'critical';
        }
        if ($percent >= $warnAt) {
            return 'warning';
        }

        return 'healthy';
    }

    /**
     * @return array{bytes: int, file_count: int}
     */
    private function directoryStats(string $directory): array
    {
        if (! is_dir($directory)) {
            return ['bytes' => 0, 'file_count' => 0];
        }

        $bytes = 0;
        $files = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );

            foreach ($iterator as $item) {
                if ($item->isFile() && ! $item->isLink()) {
                    $size = @filesize($item->getPathname());
                    if ($size !== false) {
                        $bytes += (int) $size;
                    }
                    $files++;
                }
            }
        } catch (\Throwable) {
            // Skip unreadable paths safely.
        }

        return ['bytes' => $bytes, 'file_count' => $files];
    }

    private function parseIniBytes(string $value): ?int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '-1') {
            return null;
        }

        $unit = strtolower(substr($trimmed, -1));
        $number = (float) $trimmed;

        return match ($unit) {
            'g' => (int) ($number * 1024 * 1024 * 1024),
            'm' => (int) ($number * 1024 * 1024),
            'k' => (int) ($number * 1024),
            default => (int) $number,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function pruneStaleTokens(): array
    {
        $staleCutoff = now()->subDays(30);
        $deleted = PersonalAccessToken::query()
            ->where(function ($query) use ($staleCutoff): void {
                $query->where(function ($q): void {
                    $q->whereNotNull('expires_at')->where('expires_at', '<', now());
                })->orWhere(function ($q) use ($staleCutoff): void {
                    $q->whereNotNull('last_used_at')->where('last_used_at', '<', $staleCutoff);
                })->orWhere(function ($q) use ($staleCutoff): void {
                    $q->whereNull('last_used_at')->where('created_at', '<', $staleCutoff);
                });
            })
            ->delete();

        return [
            'deleted_tokens' => $deleted,
            'message' => "Pruned {$deleted} expired or stale API token(s).",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function clearAppCaches(): array
    {
        $keys = [
            'pikit:admin:metrics:today_ops',
            'pikit:admin:metrics:overview',
            'pikit:ref:active_depots',
            'pikit:ref:active_options',
            AppContentService::PUBLIC_CACHE_KEY,
            SessionTimeoutService::CACHE_KEY,
            RecordPerformanceMetrics::SLOW_ROUTES_KEY,
        ];

        foreach ($keys as $key) {
            Cache::forget($key);
        }

        return [
            'cleared_keys' => count($keys),
            'message' => 'Cleared application reference, content, and dashboard metric caches.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trimLogs(): array
    {
        $logPath = storage_path('logs/laravel.log');
        if (! is_file($logPath)) {
            return [
                'freed_bytes' => 0,
                'message' => 'No laravel.log file found to trim.',
            ];
        }

        $previousSize = (int) (@filesize($logPath) ?: 0);
        @file_put_contents($logPath, '');

        return [
            'freed_bytes' => $previousSize,
            'message' => 'Cleared laravel.log (freed '.number_format($previousSize / 1024, 1).' KB).',
        ];
    }
}
