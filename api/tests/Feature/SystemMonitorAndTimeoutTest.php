<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Security\SessionTimeoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SystemMonitorAndTimeoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_timeout_defaults_match_admin_customer_and_rider_roles(): void
    {
        $service = app(SessionTimeoutService::class);

        $this->assertSame([
            'admin_minutes' => 15,
            'customer_minutes' => 30,
            'rider_minutes' => 60,
        ], $service->all());

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);

        $this->assertSame(15, $service->forUser($admin));
        $this->assertSame(30, $service->forUser($customer));
        $this->assertSame(60, $service->forUser($rider));
    }

    public function test_admin_can_update_role_session_timeouts_and_audit_log_is_recorded(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/session-timeouts', [
                'admin_minutes' => 20,
                'customer_minutes' => 45,
                'rider_minutes' => 90,
            ])
            ->assertOk()
            ->assertJsonPath('session_timeouts.admin_minutes', 20)
            ->assertJsonPath('session_timeouts.customer_minutes', 45)
            ->assertJsonPath('session_timeouts.rider_minutes', 90);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/admin-security')
            ->assertOk()
            ->assertJsonPath('session_timeouts.admin_minutes', 20)
            ->assertJsonPath('session_timeouts.customer_minutes', 45)
            ->assertJsonPath('session_timeouts.rider_minutes', 90);

        $service = app(SessionTimeoutService::class);
        $this->assertSame(20, $service->forUser($admin));
        $this->assertSame(45, $service->forUser($customer));
        $this->assertSame(90, $service->forUser($rider));

        $this->assertTrue(
            AuditLog::query()->where('action', 'security.session_timeouts.updated')->exists(),
        );
    }

    public function test_api_idle_timeout_rejects_expired_tokens_and_ignores_background_polls(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $newToken = $customer->createToken('android-app');
        $tokenModel = $newToken->accessToken;
        $bearer = $newToken->plainTextToken;

        // First interactive call succeeds and includes server-resolved session_timeout_minutes.
        $this->withToken($bearer)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.session_timeout_minutes', 30);

        // Simulate 31 minutes of idle time on the token activity key.
        $cacheKey = "pikit:api_token_last_active:{$tokenModel->id}";
        Cache::put($cacheKey, now()->subMinutes(31)->timestamp, 3600);

        // A background poll must NOT reset the idle clock and must be rejected once past timeout.
        $this->withToken($bearer)
            ->withHeader('X-Pikit-Background-Poll', '1')
            ->getJson('/api/v1/me/notifications')
            ->assertStatus(401)
            ->assertJsonPath('code', 'session_timeout');

        $this->assertNull(PersonalAccessToken::query()->find($tokenModel->id));
    }

    public function test_api_background_poll_does_not_extend_active_idle_timer(): void
    {
        $rider = User::factory()->create(['role' => UserRole::RIDER]);
        $newToken = $rider->createToken('rider-app');
        $tokenModel = $newToken->accessToken;
        $bearer = $newToken->plainTextToken;

        $oldTimestamp = now()->subMinutes(20)->timestamp;
        $cacheKey = "pikit:api_token_last_active:{$tokenModel->id}";
        Cache::put($cacheKey, $oldTimestamp, 7200);

        // Rider timeout is 60m, so 20m idle succeeds, and background poll leaves timestamp untouched.
        $this->withToken($bearer)
            ->withHeader('X-Pikit-Background-Poll', '1')
            ->getJson('/api/v1/me/notifications')
            ->assertOk();

        $this->assertSame($oldTimestamp, (int) Cache::get($cacheKey));
    }

    public function test_admin_idle_timeout_middleware_logs_out_inactive_admin_session(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->actingAs($admin)
            ->withSession(['admin_last_activity_at' => now()->subMinutes(20)->timestamp])
            ->getJson('/admin/api/system-monitor')
            ->assertStatus(401)
            ->assertJsonPath('code', 'session_timeout');

        $this->assertGuest('web');
    }

    public function test_system_monitor_snapshot_and_maintenance_endpoints_work_for_admins_only(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->actingAs($customer)
            ->getJson('/admin/api/system-monitor')
            ->assertStatus(403);

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $staleToken = $customer->createToken('expired-device')->accessToken;
        $staleToken->forceFill([
            'expires_at' => now()->subDay(),
            'last_used_at' => now()->subDays(2),
        ])->save();

        $this->actingAs($admin)
            ->getJson('/admin/api/system-monitor')
            ->assertOk()
            ->assertJsonStructure([
                'overall_status',
                'collected_at',
                'host' => ['hostname', 'os', 'php_version', 'laravel_version', 'environment'],
                'disk' => ['total_bytes', 'free_bytes', 'used_bytes', 'used_percent', 'breakdown'],
                'memory' => ['php_usage_bytes', 'php_peak_bytes', 'source'],
                'database' => ['connected', 'driver', 'ping_ms', 'tables'],
                'performance' => ['window_minutes', 'total_requests', 'avg_latency_ms', 'p95_latency_ms', 'slow_routes'],
                'runtime' => ['queue_connection', 'active_api_tokens_15m', 'total_api_tokens', 'session_timeouts'],
            ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/system-monitor/maintenance/prune-stale-tokens')
            ->assertOk()
            ->assertJsonPath('details.deleted_tokens', 1);

        $this->assertNull(PersonalAccessToken::query()->find($staleToken->id));
    }
}
