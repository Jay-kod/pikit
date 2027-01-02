<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Admin\IncidentTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientTelemetryController extends Controller
{
    public function __construct(
        private readonly IncidentTrackerService $incidents,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => ['required', 'string', 'in:api_error,client_error,retry_recovered,refresh_recovery'],
            'platform' => ['nullable', 'string', 'in:web,android,ios'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'route' => ['nullable', 'string', 'max:180'],
            'endpoint' => ['nullable', 'string', 'max:180'],
            'http_status' => ['nullable', 'integer', 'min:0', 'max:599'],
            'summary' => ['required', 'string', 'max:255'],
            'context' => ['nullable', 'array'],
        ]);

        $eventType = $validated['event_type'];
        $endpoint = isset($validated['endpoint']) ? trim((string) $validated['endpoint']) : null;
        $httpStatus = isset($validated['http_status']) ? (int) $validated['http_status'] : null;

        $component = match (true) {
            $endpoint !== null && (str_contains($endpoint, 'email') || str_contains($endpoint, 'otp')) => 'brevo-email',
            $endpoint !== null && (str_contains($endpoint, 'paystack') || str_contains($endpoint, 'payment')) => 'paystack',
            $endpoint !== null && (str_contains($endpoint, 'route') || str_contains($endpoint, 'map')) => 'google-routes',
            $endpoint !== null && str_contains($endpoint, 'google') => 'google-signin',
            $eventType === 'client_error' => 'client-app',
            default => 'api-runtime',
        };

        $severity = match ($eventType) {
            'client_error' => 'critical',
            'api_error' => ($httpStatus === 0 || ($httpStatus !== null && $httpStatus >= 500)) ? 'critical' : 'warning',
            'refresh_recovery' => 'warning',
            'retry_recovered' => 'info',
            default => 'warning',
        };

        $resolutionHint = match ($eventType) {
            'refresh_recovery' => 'A user had to refresh/reload the app before an action succeeded. Check stale state, cache headers, or intermittent API errors on this route.',
            'retry_recovered' => 'A request failed first and succeeded on retry. Check network timeouts, cold starts, or transient server errors.',
            'client_error' => 'Inspect client stack context and reproduce on the reported route and app version.',
            default => 'Check API logs and System health status for the failing endpoint or integration.',
        };

        $user = $request->user('sanctum');
        $role = $user?->role;
        $roleValue = is_object($role) && property_exists($role, 'value')
            ? (string) $role->value
            : (is_string($role) ? $role : null);

        $context = is_array($validated['context'] ?? null) ? array_slice($validated['context'], 0, 12, true) : [];
        if (! empty($validated['app_version'])) {
            $context['app_version'] = $validated['app_version'];
        }
        if (! empty($validated['route'])) {
            $context['route'] = $validated['route'];
        }

        $incident = $this->incidents->record([
            'component' => $component,
            'category' => $eventType,
            'severity' => $severity,
            'source' => $validated['platform'] ?? 'web',
            'endpoint' => $endpoint,
            'http_status' => $httpStatus,
            'user_id' => $user?->id,
            'user_role' => $roleValue,
            'summary' => $validated['summary'],
            'resolution_hint' => $resolutionHint,
            'fingerprint_key' => implode('|', [
                $eventType,
                $validated['platform'] ?? 'web',
                $endpoint ?? ($validated['route'] ?? 'app'),
                (string) ($httpStatus ?? ''),
            ]),
            'context' => $context,
        ]);

        return response()->json([
            'recorded' => true,
            'incident_id' => $incident?->id,
        ], 202);
    }
}
