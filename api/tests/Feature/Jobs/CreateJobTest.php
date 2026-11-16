<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Job;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CreateJobTest extends TestCase
{
    use RefreshDatabase;

    protected Depot $depot;
    protected SpeedTier $speedTier;
    protected SizeTier $sizeTier;
    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('base_fee_kobo', '50000');
        Setting::set('commission_percent', '20');
        Setting::set('free_waiting_minutes', '15');
        Setting::set('waiting_fee_per_10min_kobo', '20000');

        DistanceBand::create(['min_km' => 0.00, 'max_km' => 5.00, 'fee_kobo' => 50000]);
        DistanceBand::create(['min_km' => 5.01, 'max_km' => 15.00, 'fee_kobo' => 100000]);

        $this->depot = Depot::create([
            'name' => 'Keffi Main Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Bridge',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $this->speedTier = SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        $this->sizeTier = SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Small Parcel',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'phone' => '+2348011112222',
            'profile_completed_at' => now(),
        ]);
    }

    public function test_unauthenticated_user_cannot_create_job(): void
    {
        $response = $this->postJson('/api/v1/jobs', []);

        $response->assertUnauthorized();
    }

    public function test_user_with_incomplete_profile_cannot_create_job(): void
    {
        $incompleteUser = User::factory()->create([
            'phone' => null,
            'profile_completed_at' => null,
        ]);

        $response = $this->actingAs($incompleteUser, 'sanctum')
            ->postJson('/api/v1/jobs', [
                'depot_id' => $this->depot->id,
            ]);

        $response->assertForbidden();
    }

    public function test_create_job_validates_required_fields(): void
    {
        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'depot_id',
                'goods_description',
                'size_tier_id',
                'speed_tier_id',
                'collector_name',
                'collector_phone',
                'dropoff_address',
                'dropoff_landmark',
                'receiver_name',
                'receiver_phone',
            ]);
    }

    public function test_customer_can_create_job_successfully(): void
    {
        Event::fake([JobStatusChanged::class]);

        $payload = [
            'depot_id' => $this->depot->id,
            'waybill_number' => 'WB-998822',
            'goods_description' => 'Carton of textbooks',
            'size_tier_id' => $this->sizeTier->id,
            'speed_tier_id' => $this->speedTier->id,
            'collector_name' => 'John Waybill Agent',
            'collector_phone' => '+2348033334444',
            'collector_note' => 'Show ID card at counter 4',
            'dropoff_address' => 'High Court Road, Keffi',
            'dropoff_landmark' => 'Opposite Total filling station',
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'receiver_name' => 'Ahmed Sani',
            'receiver_phone' => '+2348055556666',
        ];

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', $payload);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'job' => [
                    'id',
                    'reference',
                    'status',
                    'customer_id',
                    'total_kobo',
                    'delivery_pin',
                    'price_lines' => [
                        '*' => ['type', 'label', 'amount_kobo'],
                    ],
                    'status_history' => [
                        '*' => ['to_status', 'created_at'],
                    ],
                ],
            ])
            ->assertJson([
                'job' => [
                    'status' => JobStatus::AWAITING_PAYMENT->value,
                    'customer_id' => $this->customer->id,
                    'total_kobo' => 100000, // 50,000 base + 50,000 distance
                ],
            ]);

        $jobId = $response->json('job.id');
        $reference = $response->json('job.reference');

        // Reference format PKT-XXXXX
        $this->assertStringStartsWith('PKT-', $reference);

        // Check database
        $this->assertDatabaseHas('jobs', [
            'id' => $jobId,
            'reference' => $reference,
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT->value,
            'total_kobo' => 100000,
        ]);

        // Check price lines written
        $this->assertDatabaseHas('job_price_lines', [
            'job_id' => $jobId,
            'type' => 'base',
            'amount_kobo' => 50000,
        ]);

        // Check status history audit trail
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $jobId,
            'to_status' => JobStatus::AWAITING_PAYMENT->value,
            'actor_id' => $this->customer->id,
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_customer_can_view_own_job_but_not_others(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'depot_id' => $this->depot->id,
            'speed_tier_id' => $this->speedTier->id,
            'size_tier_id' => $this->sizeTier->id,
            'delivery_pin' => '4567',
        ]);

        // Customer views own job
        $response = $this->actingAs($this->customer, 'sanctum')
            ->getJson("/api/v1/jobs/{$job->id}");

        $response->assertOk()
            ->assertJsonPath('data.delivery_pin', '4567');

        // Another customer tries to view
        $otherCustomer = User::factory()->create(['profile_completed_at' => now()]);

        $unauthorizedResponse = $this->actingAs($otherCustomer, 'sanctum')
            ->getJson("/api/v1/jobs/{$job->id}");

        $unauthorizedResponse->assertForbidden();
    }
}
