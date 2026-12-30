<?php

namespace Tests\Feature\Notifications;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_and_mark_only_their_own_notifications_read(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $otherAdmin = User::factory()->create(['role' => UserRole::ADMIN]);
        $service = app(NotificationService::class);
        $service->sendInAppNotification($admin, 'Delivery update', 'A delivery was completed.', [
            'actor_name' => 'Operations',
            'reason' => 'Handoff confirmed',
        ]);
        $service->sendInAppNotification($otherAdmin, 'Private update', 'For another admin only.');

        $listing = $this->actingAs($admin)
            ->getJson('/admin/api/sections/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('rows.0.title', 'Delivery update')
            ->assertJsonPath('rows.0.actor', 'Operations')
            ->assertJsonPath('rows.0.reason', 'Handoff confirmed')
            ->assertJsonCount(1, 'rows');

        $notificationId = $listing->json('rows.0.id');
        $this->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->patchJson("/admin/api/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('id', $notificationId)
            ->assertJsonPath('unread_count', 0);

        $this->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($otherAdmin)
            ->patchJson("/admin/api/notifications/{$notificationId}/read")
            ->assertNotFound();
    }

    public function test_admin_notifications_support_filtering_search_pagination_and_metadata(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $service = app(NotificationService::class);

        $failedId = $service->sendInAppNotification($admin, 'Delivery PKT-1001: failed delivery', 'Customer unreachable.', [
            'event' => 'job_status_changed',
            'job_id' => '101',
            'reference' => 'PKT-1001',
            'status' => 'failed_delivery',
            'from_status' => 'arrived',
            'actor_name' => 'Rider Musa',
            'reason' => 'Gate locked',
        ]);
        $reassignedId = $service->sendInAppNotification($admin, 'Rider reassigned: PKT-1002', 'Switched rider.', [
            'event' => 'job_rider_reassigned',
            'job_id' => '102',
            'reference' => 'PKT-1002',
            'actor_name' => 'Dispatch Lead',
            'reason' => 'Vehicle breakdown',
        ]);
        $draftId = $service->sendInAppNotification($admin, 'Request draft started', 'Customer saved draft.', [
            'event' => 'job_draft_created',
            'draft_id' => '55',
            'customer_id' => '88',
            'actor_name' => 'Ada Customer',
        ]);
        $deliveredId = $service->sendInAppNotification($admin, 'Delivery PKT-1003: delivered', 'Package delivered.', [
            'event' => 'job_status_changed',
            'job_id' => '103',
            'reference' => 'PKT-1003',
            'status' => 'delivered',
            'from_status' => 'arrived',
            'actor_name' => 'Rider Tunde',
        ]);

        $this->actingAs($admin)
            ->patchJson("/admin/api/notifications/{$deliveredId}/read")
            ->assertOk();

        $this->getJson('/admin/api/sections/notifications')
            ->assertOk()
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.unread', 3)
            ->assertJsonPath('summary.read', 1)
            ->assertJsonPath('summary.attention', 2)
            ->assertJsonPath('summary.categories.deliveries', 2)
            ->assertJsonPath('summary.categories.reassignments', 1)
            ->assertJsonPath('summary.categories.drafts', 1)
            ->assertJsonPath('summary.categories.system', 0);

        $this->getJson('/admin/api/sections/notifications?state=attention')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonFragment(['id' => $failedId, 'severity' => 'critical', 'needs_attention' => true, 'job_id' => 101, 'reference' => 'PKT-1001'])
            ->assertJsonFragment(['id' => $reassignedId, 'severity' => 'warning', 'needs_attention' => true, 'category' => 'reassignments']);

        $this->getJson('/admin/api/sections/notifications?category=drafts')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('rows.0.id', $draftId)
            ->assertJsonPath('rows.0.customer_id', 88);

        $this->getJson('/admin/api/sections/notifications?search=PKT-1002')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('rows.0.id', $reassignedId);

        for ($i = 0; $i < 10; $i++) {
            $service->sendInAppNotification($admin, "Bulk notice {$i}", 'Pagination check');
        }

        $this->getJson('/admin/api/sections/notifications?per_page=10&page=2')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.total', 14)
            ->assertJsonCount(4, 'rows');
    }

    public function test_admin_can_unread_mark_all_read_delete_and_clear_read_notifications_with_isolation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $otherAdmin = User::factory()->create(['role' => UserRole::ADMIN]);
        $service = app(NotificationService::class);

        $deliveryId = $service->sendInAppNotification($admin, 'Delivery PKT-2001: paid', 'Paid job.', [
            'event' => 'job_status_changed',
            'job_id' => '201',
            'reference' => 'PKT-2001',
            'status' => 'paid',
        ]);
        $draftId = $service->sendInAppNotification($admin, 'Request draft started', 'Draft created.', [
            'event' => 'job_draft_created',
            'draft_id' => '70',
            'customer_id' => '90',
        ]);
        $otherId = $service->sendInAppNotification($otherAdmin, 'Other admin alert', 'Stay untouched.');

        $this->actingAs($admin)
            ->postJson('/admin/api/notifications/read-all', ['category' => 'deliveries'])
            ->assertOk()
            ->assertJsonPath('updated_count', 1)
            ->assertJsonPath('unread_count', 1);

        $this->patchJson("/admin/api/notifications/{$deliveryId}/unread")
            ->assertOk()
            ->assertJsonPath('id', $deliveryId)
            ->assertJsonPath('read_at', null)
            ->assertJsonPath('unread_count', 2);

        $this->postJson('/admin/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('updated_count', 2)
            ->assertJsonPath('unread_count', 0);

        $this->deleteJson("/admin/api/notifications/{$draftId}")
            ->assertOk()
            ->assertJsonPath('id', $draftId)
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('unread_count', 0);

        $this->deleteJson('/admin/api/notifications/read')
            ->assertOk()
            ->assertJsonPath('deleted_count', 1)
            ->assertJsonPath('unread_count', 0);

        $this->getJson('/admin/api/sections/notifications')
            ->assertOk()
            ->assertJsonPath('summary.total', 0)
            ->assertJsonCount(0, 'rows');

        $this->actingAs($admin)
            ->patchJson("/admin/api/notifications/{$otherId}/unread")
            ->assertNotFound();
        $this->deleteJson("/admin/api/notifications/{$otherId}")
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
    }

    public function test_non_admin_cannot_access_admin_notification_endpoints(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $this->actingAs($customer)
            ->getJson('/admin/api/sections/notifications')
            ->assertForbidden();
        $this->postJson('/admin/api/notifications/read-all')
            ->assertForbidden();
        $this->deleteJson('/admin/api/notifications/read')
            ->assertForbidden();
    }

    public function test_unread_count_endpoint_includes_live_unassigned_paid_jobs_count(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);

        $paidUnassigned = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => null,
            'status' => JobStatus::PAID,
        ]);
        Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => null,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unassigned_jobs_count', 1);

        $paidUnassigned->update([
            'rider_id' => $rider->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unassigned_jobs_count', 0);
    }
}
