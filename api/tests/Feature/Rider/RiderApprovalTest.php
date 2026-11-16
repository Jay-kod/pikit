<?php

namespace Tests\Feature\Rider;

use App\Actions\Riders\ApproveRider;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Enums\VehicleType;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiderApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_approve_pending_rider(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $rider = Rider::create([
            'user_id' => $user->id,
            'status' => RiderStatus::PENDING,
            'is_available' => false,
            'vehicle_type' => VehicleType::BIKE,
            'guarantor_name' => 'Usman Bello',
            'guarantor_phone' => '+2348011112222',
        ]);

        $action = app(ApproveRider::class);
        $approvedRider = $action->execute($rider, $admin);

        $this->assertEquals(RiderStatus::APPROVED, $approvedRider->status);
        $this->assertNotNull($approvedRider->approved_at);
        $this->assertEquals($admin->id, $approvedRider->approved_by);

        // User role promoted to rider
        $this->assertEquals(UserRole::RIDER, $user->fresh()->role);
    }

    public function test_approved_rider_can_toggle_availability(): void
    {
        $user = User::factory()->create(['role' => UserRole::RIDER]);

        $rider = Rider::factory()->approved()->create([
            'user_id' => $user->id,
            'is_available' => false,
            'vehicle_type' => VehicleType::BIKE,
            'guarantor_name' => 'Usman Bello',
            'guarantor_phone' => '+2348011112222',
        ]);

        // Toggle online
        $response = $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/rider/availability', [
                'is_available' => true,
            ]);

        $response->assertOk()
            ->assertJson([
                'is_available' => true,
                'message' => 'You are now online.',
            ]);

        $this->assertTrue($rider->fresh()->is_available);

        // Toggle offline
        $response = $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/rider/availability', [
                'is_available' => false,
            ]);

        $response->assertOk()
            ->assertJson([
                'is_available' => false,
                'message' => 'You are now offline.',
            ]);

        $this->assertFalse($rider->fresh()->is_available);
    }

    public function test_unapproved_rider_cannot_toggle_availability(): void
    {
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);

        Rider::create([
            'user_id' => $user->id,
            'status' => RiderStatus::PENDING,
            'is_available' => false,
            'vehicle_type' => VehicleType::BIKE,
            'guarantor_name' => 'Usman Bello',
            'guarantor_phone' => '+2348011112222',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/rider/availability', [
                'is_available' => true,
            ]);

        $response->assertForbidden();
    }
}

