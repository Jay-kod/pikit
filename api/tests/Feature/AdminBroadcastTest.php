<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\SendBroadcastNotificationEmail;
use App\Models\BroadcastAnnouncement;
use App\Models\Rider;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class AdminBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_load_broadcasts_section_with_accurate_audience_counts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'status' => UserStatus::ACTIVE]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        $pendingRiderUser = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $pendingRiderUser->id, 'status' => 'pending']);
        $approvedRiderUser = User::factory()->create(['role' => UserRole::RIDER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $approvedRiderUser->id, 'status' => 'approved']);
        User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::SUSPENDED]);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/broadcasts')
            ->assertOk()
            ->assertJsonPath('audience_counts.customers', 1)
            ->assertJsonPath('audience_counts.riders', 2)
            ->assertJsonPath('audience_counts.all', 3)
            ->assertJsonStructure(['defaults' => ['app_version', 'download_url'], 'rows']);
    }

    public function test_admin_can_send_app_update_to_all_customers_and_riders(): void
    {
        Bus::fake();

        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'status' => UserStatus::ACTIVE]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        $pendingRider = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $pendingRider->id, 'status' => 'pending']);
        $approvedRider = User::factory()->create(['role' => UserRole::RIDER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $approvedRider->id, 'status' => 'approved']);

        $response = $this->actingAs($admin)
            ->postJson('/admin/api/broadcasts', [
                'type' => 'app_update',
                'audience' => 'all',
                'title' => 'New Pikit v1.0.9 update',
                'body' => 'Download the latest release for new features and fixes.',
                'highlights' => ['On-duty rider banner toggle', 'Faster delivery tracking'],
                'app_version' => '1.0.9',
                'download_url' => 'https://pikit-api-production.up.railway.app/downloads/pikit.apk',
                'show_banner' => true,
                'send_email' => true,
            ]);

        $response->assertCreated()
            ->assertJsonPath('broadcast.recipients_count', 3)
            ->assertJsonPath('broadcast.app_version', '1.0.9')
            ->assertJsonPath('broadcast.is_active', true);

        $broadcastId = (int) $response->json('broadcast.id');

        $this->assertDatabaseHas('broadcast_announcements', [
            'id' => $broadcastId,
            'type' => 'app_update',
            'audience' => 'all',
            'recipients_count' => 3,
        ]);

        foreach ([$customer, $pendingRider, $approvedRider] as $recipient) {
            $this->assertDatabaseHas('notifications', [
                'notifiable_id' => $recipient->id,
                'type' => CustomerAppNotification::class,
            ]);
            $notification = $recipient->notifications()->firstOrFail();
            $this->assertSame('1.0.9', $notification->data['data']['app_version'] ?? null);
            $this->assertSame(['On-duty rider banner toggle', 'Faster delivery tracking'], $notification->data['data']['highlights'] ?? null);
        }

        $this->assertSame(0, $admin->notifications()->count());
        Bus::assertDispatchedTimes(SendBroadcastNotificationEmail::class, 3);
    }

    public function test_audience_scoping_separates_customers_and_riders_on_send_and_live_banner(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'status' => UserStatus::ACTIVE]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        $pendingRider = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $pendingRider->id, 'status' => 'pending']);
        $approvedRider = User::factory()->create(['role' => UserRole::RIDER, 'status' => UserStatus::ACTIVE]);
        Rider::factory()->create(['user_id' => $approvedRider->id, 'status' => 'approved']);

        $riderBroadcast = $this->actingAs($admin)
            ->postJson('/admin/api/broadcasts', [
                'type' => 'app_update',
                'audience' => 'riders',
                'title' => 'Rider app v1.0.9',
                'body' => 'Update for rider shift toggle improvements.',
                'highlights' => ['Clear On duty / Off duty pill'],
                'app_version' => '1.0.9',
                'download_url' => 'https://pikit-api-production.up.railway.app/downloads/pikit.apk',
                'show_banner' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('broadcast.recipients_count', 2)
            ->json('broadcast.id');

        $this->assertSame(0, $customer->notifications()->count());
        $this->assertSame(1, $pendingRider->notifications()->count());
        $this->assertSame(1, $approvedRider->notifications()->count());

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me/broadcast')
            ->assertOk()
            ->assertJsonPath('broadcast', null);

        $this->actingAs($pendingRider, 'sanctum')
            ->getJson('/api/v1/me/broadcast')
            ->assertOk()
            ->assertJsonPath('broadcast.id', $riderBroadcast);

        $this->actingAs($approvedRider, 'sanctum')
            ->getJson('/api/v1/me/broadcast')
            ->assertOk()
            ->assertJsonPath('broadcast.id', $riderBroadcast);

        $this->actingAs($admin)
            ->postJson('/admin/api/broadcasts/'.$riderBroadcast.'/deactivate')
            ->assertOk()
            ->assertJsonPath('broadcast.is_active', false);

        $this->actingAs($approvedRider, 'sanctum')
            ->getJson('/api/v1/me/broadcast')
            ->assertOk()
            ->assertJsonPath('broadcast', null);
    }

    public function test_non_admin_cannot_send_or_deactivate_broadcasts(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER, 'status' => UserStatus::ACTIVE]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'status' => UserStatus::ACTIVE]);
        $broadcast = BroadcastAnnouncement::query()->create([
            'created_by' => $admin->id,
            'type' => 'announcement',
            'audience' => 'all',
            'title' => 'Maintenance notice',
            'body' => 'Scheduled maintenance tonight.',
            'show_banner' => true,
            'is_active' => true,
            'sent_at' => now(),
        ]);

        $this->actingAs($customer)
            ->postJson('/admin/api/broadcasts', [
                'type' => 'announcement',
                'audience' => 'all',
                'title' => 'Unauthorized',
                'body' => 'Should fail.',
            ])
            ->assertForbidden();

        $this->actingAs($customer)
            ->postJson('/admin/api/broadcasts/'.$broadcast->id.'/deactivate')
            ->assertForbidden();
    }
}
