<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Depot;
use App\Models\SystemIncident;
use App\Models\User;
use App\Services\Admin\SystemHealthService;
use App\Services\IntegrationCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminSystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_run_live_checks_that_open_and_auto_resolve_brevo_faults(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        Depot::factory()->create();

        app(IntegrationCredentialService::class)->saveBrevoEmailSettings(
            'xkeysib-test-brevo-api-key-123456',
            'verified-sender@example.test',
            'Pikit',
        );

        config([
            'paystack.secret_key' => 'sk_test_123456',
            'paystack.payment_url' => 'https://api.paystack.co',
            'services.google_maps.routes_api_key' => 'routes-key',
            'services.google_maps.routes_url' => 'https://routes.googleapis.com/directions/v2:computeRoutes',
            'services.google.client_id_web' => 'google-client-id',
            'services.firebase.credentials' => null,
        ]);

        Http::fake([
            '*api.brevo.com/v3/account*' => Http::sequence()
                ->push(['message' => 'IP 162.220.234.101 is not authorized'], 401)
                ->push(['email' => 'noreply@pikit.ng', 'plan' => []], 200),
            '*api.paystack.co/balance*' => Http::response(['status' => true, 'data' => []], 200),
            '*routes.googleapis.com/*' => Http::response(['routes' => [['distanceMeters' => 1000]]], 200),
            '*accounts.google.com/.well-known/openid-configuration*' => Http::response(['issuer' => 'https://accounts.google.com'], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/system-health/check-all')
            ->assertOk()
            ->assertJsonPath('summary.overall_status', 'critical')
            ->assertJsonPath('summary.open_incidents_count', 1);

        $brevoIncident = SystemIncident::query()->where('component', 'brevo-email')->first();
        $this->assertNotNull($brevoIncident);
        $this->assertSame('open', $brevoIncident->status);
        $this->assertSame('component_fault', $brevoIncident->category);
        $this->assertSame(401, $brevoIncident->http_status);
        $this->assertNotEmpty($brevoIncident->resolution_hint);

        $this->assertTrue(
            DatabaseNotification::query()
                ->where('notifiable_id', $admin->id)
                ->get()
                ->contains(fn (DatabaseNotification $n): bool => ($n->data['data']['event'] ?? $n->data['event'] ?? null) === 'system_incident'),
        );

        $this->actingAs($admin)
            ->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('open_incidents_count', 1);

        // Now Brevo responds 200 OK -> probing single component auto-resolves open fault incident.
        $this->actingAs($admin)
            ->postJson('/admin/api/system-health/components/brevo-email/check')
            ->assertOk()
            ->assertJsonPath('tested_component.status', 'healthy')
            ->assertJsonPath('overview.summary.open_incidents_count', 0);

        $this->assertSame('resolved', $brevoIncident->fresh()->status);
    }

    public function test_client_telemetry_records_failures_refresh_recoveries_and_redacts_secrets(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        // Duplicate 5xx API failures from web deduplicate into one open incident.
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/telemetry/client-events', [
                'event_type' => 'api_error',
                'platform' => 'web',
                'app_version' => '1.0.19',
                'route' => '/verify-email',
                'endpoint' => 'POST /auth/email-verification/send',
                'http_status' => 503,
                'summary' => 'OTP send failed using key xkeysib-abcdef1234567890',
                'context' => [
                    'api_key' => 'sk_live_secret_value_should_redact',
                    'attempt' => 1,
                ],
            ])
            ->assertStatus(202)
            ->assertJsonPath('recorded', true);

        $apiIncident = SystemIncident::query()
            ->where('category', 'api_error')
            ->where('component', 'brevo-email')
            ->first();
        $this->assertNotNull($apiIncident);
        $this->assertStringNotContainsString('xkeysib-abcdef', $apiIncident->summary);
        $this->assertStringContainsString('[REDACTED_BREVO_KEY]', $apiIncident->summary);
        $this->assertArrayNotHasKey('api_key', $apiIncident->context ?? []);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/telemetry/client-events', [
                'event_type' => 'api_error',
                'platform' => 'web',
                'app_version' => '1.0.19',
                'route' => '/verify-email',
                'endpoint' => 'POST /auth/email-verification/send',
                'http_status' => 503,
                'summary' => 'OTP send failed again',
            ])
            ->assertStatus(202);

        $this->assertSame(2, $apiIncident->fresh()->occurrences);

        // Refresh recovery event from Android triggers an admin alert.
        $this->postJson('/api/v1/telemetry/client-events', [
            'event_type' => 'refresh_recovery',
            'platform' => 'android',
            'app_version' => '1.0.19',
            'route' => '/customer',
            'endpoint' => 'GET /jobs',
            'http_status' => 0,
            'summary' => 'User recovered GET /jobs after refreshing the app.',
        ])->assertStatus(202);

        $this->assertDatabaseHas('system_incidents', [
            'category' => 'refresh_recovery',
            'source' => 'android',
            'status' => 'open',
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/system-health?category=refresh_recovery')
            ->assertOk()
            ->assertJsonPath('incidents.summary.refresh_recoveries_24h', 1)
            ->assertJsonCount(1, 'incidents.rows');
    }

    public function test_admin_can_resolve_and_clear_resolved_incidents_and_non_admins_are_forbidden(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $this->actingAs($customer)
            ->getJson('/admin/api/system-health')
            ->assertForbidden();

        $incident = SystemIncident::query()->create([
            'fingerprint' => hash('sha256', 'test-resolve-1'),
            'severity' => 'warning',
            'category' => 'client_error',
            'component' => 'client-app',
            'source' => 'web',
            'summary' => 'Sample client exception',
            'occurrences' => 1,
            'status' => 'open',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson("/admin/api/system-health/incidents/{$incident->id}/resolve", [
                'note' => 'Patched in v1.0.19',
            ])
            ->assertOk()
            ->assertJsonPath('incident.status', 'resolved');

        $this->assertTrue(
            AuditLog::query()->where('action', 'system_health.incident_resolved')->exists(),
        );

        $this->actingAs($admin)
            ->postJson('/admin/api/system-health/incidents/clear-resolved')
            ->assertOk()
            ->assertJsonPath('deleted_count', 1);

        $this->assertDatabaseMissing('system_incidents', ['id' => $incident->id]);
    }

    public function test_scheduled_health_check_command_succeeds_when_configured_services_are_healthy(): void
    {
        Depot::factory()->create();

        config([
            'paystack.secret_key' => 'sk_test_123456',
            'paystack.payment_url' => 'https://api.paystack.co',
            'services.google_maps.routes_api_key' => null,
            'services.google.client_id_web' => null,
            'services.google.client_id_android' => null,
            'services.google.client_id_ios' => null,
            'services.firebase.credentials' => null,
        ]);

        Http::fake([
            '*api.paystack.co/balance*' => Http::response(['status' => true, 'data' => []], 200),
            '*api.brevo.com/*' => Http::response(['email' => 'noreply@pikit.ng'], 200),
        ]);

        $overview = app(SystemHealthService::class)->overview(true);
        $this->assertSame(0, $overview['summary']['critical_count'] ?? -1, json_encode($overview['components']));

        $this->artisan('system:check-health')
            ->assertExitCode(0);
    }
}
