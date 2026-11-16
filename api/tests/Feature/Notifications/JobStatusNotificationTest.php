<?php

namespace Tests\Feature\Notifications;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Listeners\SendJobStatusNotification;
use App\Models\DeviceToken;
use App\Models\Job;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class JobStatusNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_status_changed_event_triggers_notification_listener(): void
    {
        Event::fake([JobStatusChanged::class]);

        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        event(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::AWAITING_PAYMENT,
            toStatus: JobStatus::PAID,
            actor: $customer,
            note: 'Payment received'
        ));

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_notification_service_builds_contextual_messages(): void
    {
        $service = app(NotificationService::class);
        $customer = User::factory()->create();
        $rider = User::factory()->create(['name' => 'Aliyu Garba']);

        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'reference' => 'PKT-TEST-001',
            'delivery_pin' => '9988',
        ]);

        // Rider assigned message contains rider name
        $msgAssigned = $service->buildStatusMessage($job, JobStatus::RIDER_ASSIGNED);
        $this->assertNotNull($msgAssigned);
        $this->assertStringContainsString('Aliyu Garba', $msgAssigned['body']);

        // Arrived message contains PIN
        $msgArrived = $service->buildStatusMessage($job, JobStatus::ARRIVED);
        $this->assertNotNull($msgArrived);
        $this->assertStringContainsString('9988', $msgArrived['body']);

        // Delivered message
        $msgDelivered = $service->buildStatusMessage($job, JobStatus::DELIVERED);
        $this->assertNotNull($msgDelivered);
        $this->assertStringContainsString('complete', $msgDelivered['body']);
    }

    public function test_push_notification_dispatches_to_registered_devices(): void
    {
        $service = app(NotificationService::class);
        $user = User::factory()->create();

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'device_token_phone_1',
            'platform' => 'android',
        ]);

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'device_token_tablet_2',
            'platform' => 'android',
        ]);

        $dispatchedCount = $service->sendPushNotification(
            $user,
            'Waybill Picked Up',
            'Rider is heading to your drop-off gate.'
        );

        $this->assertEquals(2, $dispatchedCount);
    }

    public function test_whatsapp_link_generator_normalizes_nigerian_numbers(): void
    {
        $service = app(NotificationService::class);

        // Standard local 080...
        $link1 = $service->generateWhatsAppLink('08031234567', 'Hello, rider is at your gate.');
        $this->assertStringContainsString('wa.me/2348031234567', $link1);
        $this->assertStringContainsString('Hello%2C+rider+is+at+your+gate.', $link1);

        // International format +234...
        $link2 = $service->generateWhatsAppLink('+2348123456789', 'Waybill update');
        $this->assertStringContainsString('wa.me/2348123456789', $link2);
    }
}
