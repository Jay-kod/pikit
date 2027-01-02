<?php

namespace App\Services\Admin;

use App\Models\SystemIncident;
use App\Services\FirebaseConfiguration;
use App\Services\IntegrationCredentialService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemHealthService
{
    public const string EXTERNAL_CACHE_KEY = 'pikit:system_health:components_v1';

    public function __construct(
        private readonly IntegrationHealthService $integrationHealth,
        private readonly IntegrationCredentialService $credentials,
        private readonly IncidentTrackerService $incidents,
        private readonly FirebaseConfiguration $firebaseConfig,
    ) {}

    /**
     * Build the full System Health overview: infrastructure probes, external services, and live user/system incidents.
     *
     * @param  array<string, mixed>  $incidentFilters
     * @return array<string, mixed>
     */
    public function overview(bool $runLiveChecks = false, array $incidentFilters = []): array
    {
        $cachedExternal = Cache::get(self::EXTERNAL_CACHE_KEY);
        $cachedMap = is_array($cachedExternal) ? $cachedExternal : [];

        $openFaultsByComponent = $this->openFaultsGrouped();

        $components = [
            $this->probeDatabase($openFaultsByComponent['database'] ?? null),
            $this->probeCache($openFaultsByComponent['cache'] ?? null),
            $this->probeStorage($openFaultsByComponent['storage'] ?? null),
            $this->probeQueue($openFaultsByComponent['queue'] ?? null),
            $this->probeApiRuntime($openFaultsByComponent['api-runtime'] ?? null),
        ];

        foreach (['brevo-email', 'paystack', 'google-routes', 'google-signin'] as $provider) {
            if ($runLiveChecks) {
                $result = $this->runExternalProviderProbe($provider);
                $cachedMap[$provider] = $result;
                $components[] = $result;
            } else {
                $components[] = $this->passiveExternalStatus(
                    $provider,
                    is_array($cachedMap[$provider] ?? null) ? $cachedMap[$provider] : null,
                    $openFaultsByComponent[$provider] ?? null,
                );
            }
        }

        $fcmComponent = $this->probeFcm($openFaultsByComponent['fcm'] ?? null);
        if ($runLiveChecks) {
            $cachedMap['fcm'] = $fcmComponent;
        }
        $components[] = $fcmComponent;

        if ($runLiveChecks) {
            Cache::put(self::EXTERNAL_CACHE_KEY, $cachedMap, now()->addMinutes(20));
        }

        $incidentsPayload = $this->incidents->listIncidents($incidentFilters);
        $incidentSummary = is_array($incidentsPayload['summary'] ?? null) ? $incidentsPayload['summary'] : [];

        $healthyCount = 0;
        $warningCount = 0;
        $criticalCount = 0;

        foreach ($components as $component) {
            match ($component['status'] ?? 'warning') {
                'healthy' => $healthyCount++,
                'critical' => $criticalCount++,
                default => $warningCount++,
            };
        }

        $openIncidentsCount = (int) ($incidentSummary['open_total'] ?? 0);
        $criticalIncidentsCount = (int) ($incidentSummary['critical_open'] ?? 0);

        $overallStatus = 'healthy';
        if ($criticalCount > 0 || $criticalIncidentsCount > 0) {
            $overallStatus = 'critical';
        } elseif ($warningCount > 0 || $openIncidentsCount > 0) {
            $overallStatus = 'degraded';
        }

        return [
            'title' => 'System health',
            'generated_at' => now()->toIso8601String(),
            'live_checked' => $runLiveChecks,
            'summary' => [
                'overall_status' => $overallStatus,
                'total_components' => count($components),
                'healthy_count' => $healthyCount,
                'warning_count' => $warningCount,
                'critical_count' => $criticalCount,
                'open_incidents_count' => $openIncidentsCount,
                'critical_incidents_count' => $criticalIncidentsCount,
                'refresh_recoveries_24h' => (int) ($incidentSummary['refresh_recoveries_24h'] ?? 0),
                'user_failures_24h' => (int) ($incidentSummary['user_failures_24h'] ?? 0),
                'resolved_total' => (int) ($incidentSummary['resolved_total'] ?? 0),
            ],
            'components' => $components,
            'incidents' => $incidentsPayload,
        ];
    }

    /**
     * Run a live health check for a single named component and update cached status + open fault incidents.
     *
     * @return array<string, mixed>
     */
    public function checkComponent(string $componentId): array
    {
        $openFaults = $this->openFaultsGrouped();

        $component = match ($componentId) {
            'database' => $this->probeDatabase($openFaults['database'] ?? null),
            'cache' => $this->probeCache($openFaults['cache'] ?? null),
            'storage' => $this->probeStorage($openFaults['storage'] ?? null),
            'queue' => $this->probeQueue($openFaults['queue'] ?? null),
            'api-runtime' => $this->probeApiRuntime($openFaults['api-runtime'] ?? null),
            'fcm' => $this->probeFcm($openFaults['fcm'] ?? null),
            'brevo-email', 'paystack', 'google-routes', 'google-signin' => $this->runExternalProviderProbe($componentId),
            default => null,
        };

        if ($component === null) {
            abort(404, 'Unknown system component.');
        }

        if (in_array($componentId, ['brevo-email', 'paystack', 'google-routes', 'google-signin', 'fcm'], true)) {
            $cached = Cache::get(self::EXTERNAL_CACHE_KEY);
            $cachedMap = is_array($cached) ? $cached : [];
            $cachedMap[$componentId] = $component;
            Cache::put(self::EXTERNAL_CACHE_KEY, $cachedMap, now()->addMinutes(20));
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeDatabase(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $driver = (string) config('database.default', 'unknown');

        try {
            DB::select('SELECT 1 AS ok');
            $latencyMs = $this->elapsedMs($startedAt);
            $this->incidents->resolveOpenForComponent('database', 'Database connectivity check succeeded.');

            return $this->componentPayload(
                id: 'database',
                name: 'Primary Database',
                group: 'infrastructure',
                status: $latencyMs > 800 ? 'warning' : 'healthy',
                configured: true,
                latencyMs: $latencyMs,
                message: "Connected ({$driver}) and responding in {$latencyMs} ms.",
                hint: $latencyMs > 800 ? 'Database query latency is elevated. Check DB host CPU and connection pool.' : null,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: 0,
                details: ['driver' => $driver],
            );
        } catch (Throwable $exception) {
            $latencyMs = $this->elapsedMs($startedAt);
            $hint = 'Verify DB_HOST, DB_PORT, DB_DATABASE credentials and database container availability.';

            $this->incidents->record([
                'component' => 'database',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'health_check',
                'summary' => 'Database connectivity check failed: '.$exception->getMessage(),
                'resolution_hint' => $hint,
                'fingerprint_key' => 'database_connectivity_failed',
            ]);

            return $this->componentPayload(
                id: 'database',
                name: 'Primary Database',
                group: 'infrastructure',
                status: 'critical',
                configured: true,
                latencyMs: $latencyMs,
                message: 'Database probe failed: '.$exception->getMessage(),
                hint: $hint,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: max(1, (int) ($openFault['count'] ?? 0)),
                details: ['driver' => $driver],
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeCache(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $driver = (string) config('cache.default', 'unknown');
        $probeKey = 'pikit:health:cache_probe';
        $probeValue = 'ok-'.now()->timestamp;

        try {
            Cache::put($probeKey, $probeValue, now()->addSeconds(30));
            $readBack = Cache::get($probeKey);
            $latencyMs = $this->elapsedMs($startedAt);

            if ($readBack !== $probeValue) {
                $hint = 'Cache write/read verification returned unexpected data. Check cache store permissions or Redis connection.';
                $this->incidents->record([
                    'component' => 'cache',
                    'category' => 'component_fault',
                    'severity' => 'critical',
                    'source' => 'health_check',
                    'summary' => "Cache store ({$driver}) failed read-after-write verification.",
                    'resolution_hint' => $hint,
                    'fingerprint_key' => 'cache_rw_mismatch',
                ]);

                return $this->componentPayload(
                    id: 'cache',
                    name: 'Application Cache',
                    group: 'infrastructure',
                    status: 'critical',
                    configured: true,
                    latencyMs: $latencyMs,
                    message: "Cache ({$driver}) did not return the written test key.",
                    hint: $hint,
                    checkedAt: now()->toIso8601String(),
                    testable: true,
                    manageSection: 'system-monitor',
                    openFaultCount: max(1, (int) ($openFault['count'] ?? 0)),
                    details: ['driver' => $driver],
                );
            }

            $this->incidents->resolveOpenForComponent('cache', 'Cache read/write probe passed.');

            return $this->componentPayload(
                id: 'cache',
                name: 'Application Cache',
                group: 'infrastructure',
                status: 'healthy',
                configured: true,
                latencyMs: $latencyMs,
                message: "Cache store ({$driver}) read/write passed in {$latencyMs} ms.",
                hint: null,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: 0,
                details: ['driver' => $driver],
            );
        } catch (Throwable $exception) {
            $latencyMs = $this->elapsedMs($startedAt);
            $hint = 'Check storage/framework/cache permissions or external Redis/database cache backend.';

            $this->incidents->record([
                'component' => 'cache',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'health_check',
                'summary' => 'Cache probe failed: '.$exception->getMessage(),
                'resolution_hint' => $hint,
                'fingerprint_key' => 'cache_probe_exception',
            ]);

            return $this->componentPayload(
                id: 'cache',
                name: 'Application Cache',
                group: 'infrastructure',
                status: 'critical',
                configured: true,
                latencyMs: $latencyMs,
                message: 'Cache probe failed: '.$exception->getMessage(),
                hint: $hint,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: max(1, (int) ($openFault['count'] ?? 0)),
                details: ['driver' => $driver],
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeStorage(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $storagePath = storage_path();
        $paths = [
            'app' => storage_path('app'),
            'logs' => storage_path('logs'),
            'framework_cache' => storage_path('framework/cache'),
        ];

        $unwritable = [];
        foreach ($paths as $label => $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                $unwritable[] = $label;
            }
        }

        $freeBytes = @disk_free_space($storagePath);
        $totalBytes = @disk_total_space($storagePath);
        $freeMb = is_numeric($freeBytes) ? round(((float) $freeBytes) / 1_048_576, 1) : null;
        $freePercent = is_numeric($freeBytes) && is_numeric($totalBytes) && (float) $totalBytes > 0
            ? round((((float) $freeBytes) / (float) $totalBytes) * 100, 1)
            : null;
        $latencyMs = $this->elapsedMs($startedAt);

        $status = 'healthy';
        $message = $freeMb !== null
            ? "Writable storage with {$freeMb} MB free".($freePercent !== null ? " ({$freePercent}%)." : '.')
            : 'Storage paths are writable.';
        $hint = null;

        if ($unwritable !== []) {
            $status = 'critical';
            $message = 'Unwritable storage directories: '.implode(', ', $unwritable).'.';
            $hint = 'Fix ownership/permissions on Laravel storage directories or check mounted volume state.';
        } elseif ($freeMb !== null && $freeMb < 100) {
            $status = 'critical';
            $message = "Critically low disk space: {$freeMb} MB remaining.";
            $hint = 'Open System monitor to trim logs/stale tokens or increase volume disk capacity immediately.';
        } elseif (($freeMb !== null && $freeMb < 512) || ($freePercent !== null && $freePercent < 10)) {
            $status = 'warning';
            $message = "Low disk headroom: {$freeMb} MB free ({$freePercent}%).";
            $hint = 'Review storage usage in System monitor before disk space is exhausted.';
        }

        if ($status === 'critical') {
            $this->incidents->record([
                'component' => 'storage',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'health_check',
                'summary' => $message,
                'resolution_hint' => $hint,
                'fingerprint_key' => 'storage_critical',
            ]);
        } else {
            $this->incidents->resolveOpenForComponent('storage', 'Storage checks passed.');
        }

        return $this->componentPayload(
            id: 'storage',
            name: 'Filesystem & Storage',
            group: 'infrastructure',
            status: $status,
            configured: true,
            latencyMs: $latencyMs,
            message: $message,
            hint: $hint,
            checkedAt: now()->toIso8601String(),
            testable: true,
            manageSection: 'system-monitor',
            openFaultCount: $status === 'critical' ? max(1, (int) ($openFault['count'] ?? 0)) : 0,
            details: [
                'free_mb' => $freeMb,
                'free_percent' => $freePercent,
            ],
        );
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeQueue(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $driver = (string) config('queue.default', 'sync');

        try {
            $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
            $recentFailed = Schema::hasTable('failed_jobs')
                ? DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count()
                : 0;
            $latencyMs = $this->elapsedMs($startedAt);

            $status = 'healthy';
            $message = "Queue driver '{$driver}' active · {$pendingJobs} pending, {$recentFailed} failed in 24h.";
            $hint = null;

            if ($recentFailed >= 10) {
                $status = 'critical';
                $message = "{$recentFailed} queued jobs failed in the last 24 hours (driver: {$driver}).";
                $hint = 'Inspect failed_jobs in the database or worker logs to find the failing job exception.';
                $this->incidents->record([
                    'component' => 'queue',
                    'category' => 'component_fault',
                    'severity' => 'critical',
                    'source' => 'health_check',
                    'summary' => $message,
                    'resolution_hint' => $hint,
                    'fingerprint_key' => 'queue_failed_jobs_spike',
                ]);
            } elseif ($recentFailed > 0) {
                $status = 'warning';
                $message = "{$recentFailed} failed job(s) recorded in the last 24 hours (driver: {$driver}).";
                $hint = 'Check recent failed_jobs entries and worker connectivity.';
            } else {
                $this->incidents->resolveOpenForComponent('queue', 'Queue health probe shows zero recent failed jobs.');
            }

            return $this->componentPayload(
                id: 'queue',
                name: 'Background Queue',
                group: 'infrastructure',
                status: $status,
                configured: true,
                latencyMs: $latencyMs,
                message: $message,
                hint: $hint,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: $status === 'critical' ? max(1, (int) ($openFault['count'] ?? 0)) : 0,
                details: [
                    'driver' => $driver,
                    'pending_jobs' => $pendingJobs,
                    'failed_24h' => $recentFailed,
                ],
            );
        } catch (Throwable $exception) {
            return $this->componentPayload(
                id: 'queue',
                name: 'Background Queue',
                group: 'infrastructure',
                status: 'warning',
                configured: true,
                latencyMs: $this->elapsedMs($startedAt),
                message: "Could not inspect queue tables ({$driver}): ".$exception->getMessage(),
                hint: 'Ensure queue migrations have run.',
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'system-monitor',
                openFaultCount: (int) ($openFault['count'] ?? 0),
                details: ['driver' => $driver],
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeApiRuntime(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $since = now()->subMinutes(30);

        $recentServerErrors = 0;
        $recentRecoveries = 0;

        try {
            $recentServerErrors = (int) SystemIncident::query()
                ->where('status', 'open')
                ->whereIn('category', ['api_error', 'client_error'])
                ->where('last_seen_at', '>=', $since)
                ->sum('occurrences');

            $recentRecoveries = (int) SystemIncident::query()
                ->where('status', 'open')
                ->where('category', 'refresh_recovery')
                ->where('last_seen_at', '>=', $since)
                ->sum('occurrences');
        } catch (Throwable) {
            // Keep runtime probe safe if table is unavailable.
        }

        $latencyMs = $this->elapsedMs($startedAt);
        $status = 'healthy';
        $message = 'PHP '.PHP_VERSION." · Laravel API serving cleanly ({$recentServerErrors} open user/API errors in 30m).";
        $hint = null;

        if ($recentServerErrors >= 5) {
            $status = 'critical';
            $message = "{$recentServerErrors} open API/client errors detected in the last 30 minutes.";
            $hint = 'Review the live incident feed below to inspect failing endpoints and resolve root causes.';
        } elseif ($recentServerErrors > 0 || $recentRecoveries > 0) {
            $status = 'warning';
            $message = "{$recentServerErrors} open error(s) and {$recentRecoveries} refresh recovery report(s) in the last 30 minutes.";
            $hint = 'Inspect the incident feed below for affected routes and user actions.';
        }

        return $this->componentPayload(
            id: 'api-runtime',
            name: 'API & App Runtime',
            group: 'infrastructure',
            status: $status,
            configured: true,
            latencyMs: $latencyMs,
            message: $message,
            hint: $hint,
            checkedAt: now()->toIso8601String(),
            testable: true,
            manageSection: 'system-monitor',
            openFaultCount: (int) ($openFault['count'] ?? 0) + $recentServerErrors,
            details: [
                'php_version' => PHP_VERSION,
                'recent_errors_30m' => $recentServerErrors,
                'refresh_recoveries_30m' => $recentRecoveries,
            ],
        );
    }

    /**
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function probeFcm(?array $openFault): array
    {
        $startedAt = hrtime(true);
        $rawConfig = config('services.firebase.credentials');
        $hasEnvConfig = is_string($rawConfig) && trim($rawConfig) !== '';
        $path = $this->firebaseConfig->credentialsPath();

        if (! $hasEnvConfig && $path === null) {
            return $this->componentPayload(
                id: 'fcm',
                name: 'Firebase Push (FCM)',
                group: 'integrations',
                status: 'warning',
                configured: false,
                latencyMs: $this->elapsedMs($startedAt),
                message: 'Firebase service account credentials are not configured; push notifications are disabled.',
                hint: 'Set FIREBASE_CREDENTIALS or mount the Firebase service account JSON file.',
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: (int) ($openFault['count'] ?? 0),
            );
        }

        if ($path === null) {
            $hint = 'FIREBASE_CREDENTIALS points to a missing or unreadable file.';
            $this->incidents->record([
                'component' => 'fcm',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'health_check',
                'summary' => 'Firebase service account file is missing or unreadable.',
                'resolution_hint' => $hint,
                'fingerprint_key' => 'fcm_missing_credentials_file',
            ]);

            return $this->componentPayload(
                id: 'fcm',
                name: 'Firebase Push (FCM)',
                group: 'integrations',
                status: 'critical',
                configured: true,
                latencyMs: $this->elapsedMs($startedAt),
                message: 'Configured Firebase credentials file was not found or cannot be read.',
                hint: $hint,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: max(1, (int) ($openFault['count'] ?? 0)),
            );
        }

        $decoded = json_decode((string) @file_get_contents($path), true);
        if (! is_array($decoded) || empty($decoded['project_id']) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            $hint = 'Replace FIREBASE_CREDENTIALS with a valid Firebase service account JSON containing project_id, client_email, and private_key.';
            $this->incidents->record([
                'component' => 'fcm',
                'category' => 'component_fault',
                'severity' => 'critical',
                'source' => 'health_check',
                'summary' => 'Firebase service account JSON is invalid or incomplete.',
                'resolution_hint' => $hint,
                'fingerprint_key' => 'fcm_invalid_json',
            ]);

            return $this->componentPayload(
                id: 'fcm',
                name: 'Firebase Push (FCM)',
                group: 'integrations',
                status: 'critical',
                configured: true,
                latencyMs: $this->elapsedMs($startedAt),
                message: 'Firebase service account JSON is malformed or missing required keys.',
                hint: $hint,
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: max(1, (int) ($openFault['count'] ?? 0)),
            );
        }

        $this->incidents->resolveOpenForComponent('fcm', 'Firebase service account JSON verified valid.');

        return $this->componentPayload(
            id: 'fcm',
            name: 'Firebase Push (FCM)',
            group: 'integrations',
            status: 'healthy',
            configured: true,
            latencyMs: $this->elapsedMs($startedAt),
            message: 'Firebase service account loaded for project '.$decoded['project_id'].'.',
            hint: null,
            checkedAt: now()->toIso8601String(),
            testable: true,
            manageSection: 'integrations',
            openFaultCount: 0,
            details: ['project_id' => $decoded['project_id']],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function runExternalProviderProbe(string $provider): array
    {
        $meta = $this->providerMeta($provider);
        $configured = $this->isProviderConfigured($provider);

        if (! $configured) {
            return $this->componentPayload(
                id: $provider,
                name: $meta['name'],
                group: 'integrations',
                status: 'warning',
                configured: false,
                latencyMs: 0,
                message: $meta['unconfigured_message'],
                hint: $meta['unconfigured_hint'],
                checkedAt: now()->toIso8601String(),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: 0,
            );
        }

        $startedAt = hrtime(true);
        $result = $this->integrationHealth->test($provider);
        $latencyMs = $this->elapsedMs($startedAt);
        $success = (bool) ($result['success'] ?? false);
        $message = (string) ($result['message'] ?? ($success ? 'Healthy' : 'Health probe failed'));
        $hint = isset($result['hint']) && is_string($result['hint']) ? $result['hint'] : ($success ? null : $meta['default_fault_hint']);
        $httpStatus = isset($result['http_status']) && is_numeric($result['http_status']) ? (int) $result['http_status'] : null;

        if ($success) {
            $this->incidents->resolveOpenForComponent($provider, "Live health check passed ({$message}).");

            return $this->componentPayload(
                id: $provider,
                name: $meta['name'],
                group: 'integrations',
                status: 'healthy',
                configured: true,
                latencyMs: $latencyMs,
                httpStatus: $httpStatus ?? 200,
                message: $message,
                hint: null,
                checkedAt: (string) ($result['tested_at'] ?? now()->toIso8601String()),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: 0,
            );
        }

        $this->incidents->record([
            'component' => $provider,
            'category' => 'component_fault',
            'severity' => 'critical',
            'source' => 'health_check',
            'http_status' => $httpStatus,
            'summary' => $message,
            'resolution_hint' => $hint,
            'fingerprint_key' => $provider.'_health_probe_failed',
            'context' => [
                'latency_ms' => $latencyMs,
            ],
        ]);

        return $this->componentPayload(
            id: $provider,
            name: $meta['name'],
            group: 'integrations',
            status: 'critical',
            configured: true,
            latencyMs: $latencyMs,
            httpStatus: $httpStatus,
            message: $message,
            hint: $hint,
            checkedAt: (string) ($result['tested_at'] ?? now()->toIso8601String()),
            testable: true,
            manageSection: 'integrations',
            openFaultCount: 1,
        );
    }

    /**
     * Build status without making outbound HTTP calls, prioritizing open runtime fault incidents and last cached probe.
     *
     * @param  array<string, mixed>|null  $cached
     * @param  array<string, mixed>|null  $openFault
     * @return array<string, mixed>
     */
    private function passiveExternalStatus(string $provider, ?array $cached, ?array $openFault): array
    {
        $meta = $this->providerMeta($provider);
        $configured = $this->isProviderConfigured($provider);

        if ($openFault !== null && ($openFault['count'] ?? 0) > 0) {
            return $this->componentPayload(
                id: $provider,
                name: $meta['name'],
                group: 'integrations',
                status: 'critical',
                configured: $configured,
                latencyMs: isset($cached['latency_ms']) ? (int) $cached['latency_ms'] : null,
                httpStatus: isset($openFault['http_status']) ? (int) $openFault['http_status'] : null,
                message: (string) ($openFault['summary'] ?? 'Active component fault detected.'),
                hint: is_string($openFault['resolution_hint'] ?? null) && $openFault['resolution_hint'] !== ''
                    ? $openFault['resolution_hint']
                    : $meta['default_fault_hint'],
                checkedAt: (string) ($openFault['last_seen_at'] ?? ($cached['checked_at'] ?? now()->toIso8601String())),
                testable: true,
                manageSection: 'integrations',
                openFaultCount: (int) $openFault['count'],
            );
        }

        if ($cached !== null) {
            $cached['configured'] = $configured;
            $cached['open_fault_count'] = 0;

            return $cached;
        }

        if (! $configured) {
            return $this->componentPayload(
                id: $provider,
                name: $meta['name'],
                group: 'integrations',
                status: 'warning',
                configured: false,
                latencyMs: null,
                message: $meta['unconfigured_message'],
                hint: $meta['unconfigured_hint'],
                checkedAt: null,
                testable: true,
                manageSection: 'integrations',
                openFaultCount: 0,
            );
        }

        return $this->componentPayload(
            id: $provider,
            name: $meta['name'],
            group: 'integrations',
            status: 'healthy',
            configured: true,
            latencyMs: null,
            message: 'Credentials configured. Run live check to verify upstream connectivity.',
            hint: null,
            checkedAt: null,
            testable: true,
            manageSection: 'integrations',
            openFaultCount: 0,
        );
    }

    private function isProviderConfigured(string $provider): bool
    {
        return match ($provider) {
            'brevo-email' => $this->credentials->brevoEmailConfigured(),
            'paystack' => $this->credentials->paystackSecretKey() !== null,
            'google-routes' => $this->credentials->googleMapsRoutesKey() !== null,
            'google-signin' => trim((string) ($this->credentials->googleClientIds()['web'] ?? '')) !== '',
            default => false,
        };
    }

    /**
     * @return array{name: string, unconfigured_message: string, unconfigured_hint: string, default_fault_hint: string}
     */
    private function providerMeta(string $provider): array
    {
        return match ($provider) {
            'brevo-email' => [
                'name' => 'Email Delivery (Brevo)',
                'unconfigured_message' => 'Brevo email credentials are not configured.',
                'unconfigured_hint' => 'Open Integrations to configure Brevo API or SMTP credentials.',
                'default_fault_hint' => 'Check Brevo Authorized IPs (whitelist Railway outbound IP) or verify the Brevo API key in Integrations.',
            ],
            'paystack' => [
                'name' => 'Payments (Paystack)',
                'unconfigured_message' => 'Paystack secret key is not configured.',
                'unconfigured_hint' => 'Open Integrations to add Paystack keys for checkout and transfers.',
                'default_fault_hint' => 'Verify Paystack secret key validity and live/test mode match in Integrations.',
            ],
            'google-routes' => [
                'name' => 'Google Maps & Routes',
                'unconfigured_message' => 'Google Maps Routes API key is not configured.',
                'unconfigured_hint' => 'Open Integrations to add a Google Maps Routes server API key.',
                'default_fault_hint' => 'Ensure Routes API is enabled on Google Cloud and check billing/API key restrictions.',
            ],
            'google-signin' => [
                'name' => 'Google Sign-In OAuth',
                'unconfigured_message' => 'Google OAuth Client IDs are not configured.',
                'unconfigured_hint' => 'Open Integrations to configure Google Web/Android Client IDs.',
                'default_fault_hint' => 'Verify Google Client IDs and OAuth consent/JWKS connectivity.',
            ],
            default => [
                'name' => ucfirst($provider),
                'unconfigured_message' => 'Integration is not configured.',
                'unconfigured_hint' => 'Configure credentials in Integrations.',
                'default_fault_hint' => 'Review integration settings and credentials.',
            ],
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function openFaultsGrouped(): array
    {
        try {
            $openFaults = SystemIncident::query()
                ->where('status', 'open')
                ->where('category', 'component_fault')
                ->orderByDesc('last_seen_at')
                ->get();

            $grouped = [];
            foreach ($openFaults as $fault) {
                $comp = $fault->component;
                if (! isset($grouped[$comp])) {
                    $grouped[$comp] = [
                        'count' => 1,
                        'summary' => $fault->summary,
                        'resolution_hint' => $fault->resolution_hint,
                        'http_status' => $fault->http_status,
                        'last_seen_at' => $fault->last_seen_at?->toIso8601String(),
                    ];
                } else {
                    $grouped[$comp]['count']++;
                }
            }

            return $grouped;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function componentPayload(
        string $id,
        string $name,
        string $group,
        string $status,
        bool $configured,
        ?int $latencyMs,
        string $message,
        ?string $hint,
        ?string $checkedAt,
        bool $testable,
        ?string $manageSection,
        int $openFaultCount = 0,
        ?int $httpStatus = null,
        array $details = [],
    ): array {
        return [
            'id' => $id,
            'name' => $name,
            'group' => $group,
            'status' => $status,
            'configured' => $configured,
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'message' => $message,
            'hint' => $hint,
            'checked_at' => $checkedAt,
            'testable' => $testable,
            'manage_section' => $manageSection,
            'open_fault_count' => $openFaultCount,
            'details' => $details,
        ];
    }

    private function elapsedMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
