<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\SystemIncident;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class IncidentTrackerService
{
    public const array CATEGORIES = [
        'component_fault',
        'api_error',
        'client_error',
        'retry_recovered',
        'refresh_recovery',
    ];

    public const array SOURCES = [
        'backend',
        'web',
        'android',
        'ios',
        'health_check',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Record or deduplicate an operational/client incident and alert active admins when warranted.
     *
     * @param  array<string, mixed>  $input
     */
    public function record(array $input): ?SystemIncident
    {
        try {
            $component = substr(trim((string) ($input['component'] ?? 'api')), 0, 48) ?: 'api';
            $category = (string) ($input['category'] ?? 'api_error');
            if (! in_array($category, self::CATEGORIES, true)) {
                $category = 'api_error';
            }

            $severity = (string) ($input['severity'] ?? 'warning');
            if (! in_array($severity, ['critical', 'warning', 'info'], true)) {
                $severity = 'warning';
            }

            $source = (string) ($input['source'] ?? 'backend');
            if (! in_array($source, self::SOURCES, true)) {
                $source = 'backend';
            }

            $endpoint = isset($input['endpoint']) && is_string($input['endpoint'])
                ? substr(trim($input['endpoint']), 0, 180)
                : null;
            $httpStatus = isset($input['http_status']) && is_numeric($input['http_status'])
                ? max(0, min(599, (int) $input['http_status']))
                : null;

            $summary = $this->sanitizeString((string) ($input['summary'] ?? 'System issue recorded'), 255);
            $resolutionHint = isset($input['resolution_hint']) && is_string($input['resolution_hint'])
                ? $this->sanitizeString($input['resolution_hint'], 1500)
                : null;

            $context = $this->sanitizeContext(is_array($input['context'] ?? null) ? $input['context'] : []);
            $fingerprintKey = isset($input['fingerprint_key']) && is_string($input['fingerprint_key'])
                ? $input['fingerprint_key']
                : substr($summary, 0, 100);

            $fingerprint = hash('sha256', implode('|', [
                $component,
                $category,
                $endpoint ?? '',
                (string) ($httpStatus ?? ''),
                $fingerprintKey,
            ]));

            $userId = isset($input['user_id']) && is_numeric($input['user_id']) ? (int) $input['user_id'] : null;
            $userRole = isset($input['user_role']) && is_string($input['user_role'])
                ? substr(trim($input['user_role']), 0, 32)
                : null;

            $now = now();
            $existing = SystemIncident::query()
                ->where('fingerprint', $fingerprint)
                ->where('status', 'open')
                ->where('last_seen_at', '>=', $now->copy()->subHours(24))
                ->latest('last_seen_at')
                ->first();

            if ($existing) {
                $existing->occurrences = ((int) $existing->occurrences) + 1;
                $existing->last_seen_at = $now;
                $existing->severity = $this->higherSeverity($existing->severity, $severity);
                $existing->summary = $summary;
                if ($resolutionHint !== null && $resolutionHint !== '') {
                    $existing->resolution_hint = $resolutionHint;
                }
                if ($context !== []) {
                    $existing->context = $context;
                }
                if ($existing->user_id === null && $userId !== null) {
                    $existing->user_id = $userId;
                    $existing->user_role = $userRole;
                }
                $existing->save();
                $incident = $existing;
            } else {
                $incident = SystemIncident::query()->create([
                    'fingerprint' => $fingerprint,
                    'severity' => $severity,
                    'category' => $category,
                    'component' => $component,
                    'source' => $source,
                    'endpoint' => $endpoint,
                    'http_status' => $httpStatus,
                    'user_id' => $userId,
                    'user_role' => $userRole,
                    'summary' => $summary,
                    'resolution_hint' => $resolutionHint,
                    'context' => $context !== [] ? $context : null,
                    'occurrences' => 1,
                    'status' => 'open',
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
            }

            $shouldAlert = (
                $incident->occurrences === 1
                && (
                    $incident->severity === 'critical'
                    || in_array($incident->category, ['component_fault', 'api_error', 'refresh_recovery'], true)
                )
            ) || $incident->occurrences === 5;

            if ($shouldAlert) {
                $this->notifyAdmins($incident);
            }

            return $incident;
        } catch (\Throwable) {
            return null;
        }
    }

    public function resolve(SystemIncident $incident, User $actor, ?string $note = null): SystemIncident
    {
        $context = is_array($incident->context) ? $incident->context : [];
        if ($note !== null && trim($note) !== '') {
            $context['resolution_note'] = $this->sanitizeString($note, 300);
        }

        $incident->update([
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolved_by' => $actor->id,
            'context' => $context !== [] ? $context : null,
        ]);

        $this->auditLogger->record(
            $actor,
            'system_health.incident_resolved',
            $incident,
            null,
            [
                'component' => $incident->component,
                'category' => $incident->category,
                'occurrences' => $incident->occurrences,
            ],
        );

        return $incident->fresh(['user:id,name,email', 'resolver:id,name,email']) ?? $incident;
    }

    public function resolveOpenForComponent(string $component, ?string $note = null): int
    {
        try {
            $openIncidents = SystemIncident::query()
                ->where('component', $component)
                ->where('category', 'component_fault')
                ->where('status', 'open')
                ->get();

            foreach ($openIncidents as $incident) {
                $context = is_array($incident->context) ? $incident->context : [];
                if ($note !== null && trim($note) !== '') {
                    $context['resolution_note'] = $this->sanitizeString($note, 300);
                }
                $incident->update([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                    'context' => $context !== [] ? $context : null,
                ]);
            }

            return $openIncidents->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    public function clearResolved(User $actor): int
    {
        $deleted = SystemIncident::query()
            ->where('status', 'resolved')
            ->delete();

        $this->auditLogger->record(
            $actor,
            'system_health.resolved_cleared',
            $actor,
            null,
            ['deleted_count' => $deleted],
        );

        return $deleted;
    }

    public function openCount(): int
    {
        try {
            return SystemIncident::query()->where('status', 'open')->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listIncidents(array $filters = []): array
    {
        $status = (string) ($filters['status'] ?? 'open');
        if (! in_array($status, ['open', 'resolved', 'all'], true)) {
            $status = 'open';
        }

        $category = trim((string) ($filters['category'] ?? 'all'));
        $source = trim((string) ($filters['source'] ?? 'all'));
        $search = trim((string) ($filters['search'] ?? ''));

        try {
            $since24h = now()->subHours(24);
            $summary = [
                'open_total' => SystemIncident::query()->where('status', 'open')->count(),
                'critical_open' => SystemIncident::query()->where('status', 'open')->where('severity', 'critical')->count(),
                'refresh_recoveries_24h' => (int) SystemIncident::query()
                    ->where('category', 'refresh_recovery')
                    ->where('last_seen_at', '>=', $since24h)
                    ->sum('occurrences'),
                'user_failures_24h' => (int) SystemIncident::query()
                    ->whereIn('category', ['api_error', 'client_error', 'retry_recovered', 'refresh_recovery'])
                    ->where('last_seen_at', '>=', $since24h)
                    ->sum('occurrences'),
                'resolved_total' => SystemIncident::query()->where('status', 'resolved')->count(),
            ];

            $query = SystemIncident::query()
                ->with(['user:id,name,email,role', 'resolver:id,name,email'])
                ->orderByDesc('last_seen_at');

            if ($status !== 'all') {
                $query->where('status', $status);
            }
            if ($category !== '' && $category !== 'all') {
                $query->where('category', $category);
            }
            if ($source !== '' && $source !== 'all') {
                $query->where('source', $source);
            }
            if ($search !== '') {
                $pattern = '%'.$search.'%';
                $query->where(function ($sub) use ($pattern): void {
                    $sub->where('summary', 'like', $pattern)
                        ->orWhere('component', 'like', $pattern)
                        ->orWhere('endpoint', 'like', $pattern)
                        ->orWhere('resolution_hint', 'like', $pattern);
                });
            }

            $rows = $query->limit(60)->get()->map(fn (SystemIncident $incident): array => [
                'id' => $incident->id,
                'severity' => $incident->severity,
                'category' => $incident->category,
                'component' => $incident->component,
                'source' => $incident->source,
                'endpoint' => $incident->endpoint,
                'http_status' => $incident->http_status,
                'user' => $incident->user ? [
                    'id' => $incident->user->id,
                    'name' => $incident->user->name,
                    'email' => $incident->user->email,
                    'role' => $incident->user->role?->value ?? $incident->user_role,
                ] : ($incident->user_role ? ['name' => null, 'email' => null, 'role' => $incident->user_role] : null),
                'summary' => $incident->summary,
                'resolution_hint' => $incident->resolution_hint,
                'context' => $incident->context,
                'occurrences' => $incident->occurrences,
                'status' => $incident->status,
                'first_seen_at' => $incident->first_seen_at?->toIso8601String(),
                'last_seen_at' => $incident->last_seen_at?->toIso8601String(),
                'resolved_at' => $incident->resolved_at?->toIso8601String(),
                'resolver' => $incident->resolver ? [
                    'id' => $incident->resolver->id,
                    'name' => $incident->resolver->name,
                ] : null,
            ])->values()->all();

            return [
                'summary' => $summary,
                'filters' => [
                    'status' => $status,
                    'category' => $category ?: 'all',
                    'source' => $source ?: 'all',
                    'search' => $search,
                ],
                'rows' => $rows,
            ];
        } catch (\Throwable) {
            return [
                'summary' => [
                    'open_total' => 0,
                    'critical_open' => 0,
                    'refresh_recoveries_24h' => 0,
                    'user_failures_24h' => 0,
                    'resolved_total' => 0,
                ],
                'filters' => [
                    'status' => $status,
                    'category' => $category ?: 'all',
                    'source' => $source ?: 'all',
                    'search' => $search,
                ],
                'rows' => [],
            ];
        }
    }

    private function notifyAdmins(SystemIncident $incident): void
    {
        try {
            $cooldownKey = 'pikit:incident_alert:'.$incident->fingerprint;
            if (! Cache::add($cooldownKey, true, now()->addMinutes(30))) {
                return;
            }

            $admins = User::query()
                ->where('role', UserRole::ADMIN)
                ->where('status', UserStatus::ACTIVE)
                ->get();

            if ($admins->isEmpty()) {
                return;
            }

            $title = match ($incident->category) {
                'component_fault' => "Component fault: {$incident->component}",
                'refresh_recovery' => "User had to refresh ({$incident->component})",
                'retry_recovered' => "Action failed before retry ({$incident->component})",
                'client_error' => "App UI error ({$incident->component})",
                default => "System error ({$incident->component})",
            };

            Notification::send($admins, new CustomerAppNotification(
                title: $title,
                body: $incident->summary,
                data: [
                    'event' => 'system_incident',
                    'incident_id' => $incident->id,
                    'component' => $incident->component,
                    'category' => $incident->category,
                    'severity' => $incident->severity,
                    'actor_name' => 'System Health',
                    'reason' => $incident->resolution_hint ?? '',
                ],
            ));
        } catch (\Throwable) {
            // Do not let notification failures cascade back into incident capture.
        }
    }

    private function higherSeverity(string $a, string $b): string
    {
        $rank = ['info' => 1, 'warning' => 2, 'critical' => 3];

        return ($rank[$b] ?? 0) > ($rank[$a] ?? 0) ? $b : $a;
    }

    private function sanitizeString(string $value, int $maxLength): string
    {
        $cleaned = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        $cleaned = preg_replace('/\b(?:xkeysib|xsmtpsib)-[A-Za-z0-9._-]+\b/', '[REDACTED_BREVO_KEY]', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:sk|pk)_(?:live|test)_[A-Za-z0-9._-]+\b/', '[REDACTED_KEY]', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\bAIza[0-9A-Za-z_-]{16,}\b/', '[REDACTED_GOOGLE_KEY]', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/Bearer\s+[A-Za-z0-9._|-]+/i', 'Bearer [REDACTED]', $cleaned) ?? $cleaned;

        if (mb_strlen($cleaned) > $maxLength) {
            $cleaned = rtrim(mb_substr($cleaned, 0, max(1, $maxLength - 3))).'...';
        }

        return $cleaned;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sanitized = [];
        foreach ($context as $key => $val) {
            $safeKey = substr((string) $key, 0, 48);
            if (preg_match('/password|secret|token|authorization|api_?key/i', $safeKey) === 1) {
                continue;
            }
            if (is_string($val)) {
                $sanitized[$safeKey] = $this->sanitizeString($val, 220);
            } elseif (is_int($val) || is_float($val) || is_bool($val) || $val === null) {
                $sanitized[$safeKey] = $val;
            }
        }

        return array_slice($sanitized, 0, 12, true);
    }
}
