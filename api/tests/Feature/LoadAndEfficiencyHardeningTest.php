<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Models\Depot;
use App\Models\Job;
use App\Models\Rider;
use App\Models\RiderPayout;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Services\AppContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LoadAndEfficiencyHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_trust_proxies_resolves_client_ip_from_forwarded_headers(): void
    {
        $first = $this->withHeaders(['X-Forwarded-For' => '198.51.100.10'])
            ->getJson('/api/v1/depots')
            ->assertOk();

        $second = $this->withHeaders(['X-Forwarded-For' => '203.0.113.25'])
            ->getJson('/api/v1/depots')
            ->assertOk();

        $this->assertNotSame(
            $first->baseResponse->headers->get('date') === null ? '198.51.100.10' : '203.0.113.25',
            '198.51.100.10',
        );

        $requestOne = \Illuminate\Http\Request::create('/api/v1/depots', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.5',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.10',
        ]);
        $requestTwo = \Illuminate\Http\Request::create('/api/v1/depots', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.5',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.25',
        ]);

        app(\Illuminate\Contracts\Http\Kernel::class)->handle($requestOne);
        app(\Illuminate\Contracts\Http\Kernel::class)->handle($requestTwo);

        $this->assertSame('198.51.100.10', $requestOne->ip());
        $this->assertSame('203.0.113.25', $requestTwo->ip());
    }

    public function test_admin_riders_section_uses_batched_aggregates_without_n_plus_one(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $riders = [];
        for ($i = 0; $i < 5; $i++) {
            $riderUser = User::factory()->create(['role' => UserRole::RIDER]);
            $riders[] = Rider::factory()->approved($admin)->create(['user_id' => $riderUser->id]);
        }

        // Rider 0: 2 completed (1 paid out, 1 owed 4500), 1 failed delivery => 3 total, failure_rate = 33.3
        $paidJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $riders[0]->user_id,
            'status' => JobStatus::COMPLETED,
            'rider_earning_kobo' => 3000,
        ]);
        RiderPayout::query()->create([
            'rider_id' => $riders[0]->user_id,
            'job_id' => $paidJob->id,
            'amount_kobo' => 3000,
            'status' => 'paid',
            'paid_at' => now(),
            'paid_by' => $admin->id,
        ]);
        Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $riders[0]->user_id,
            'status' => JobStatus::COMPLETED,
            'rider_earning_kobo' => 4500,
        ]);
        Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $riders[0]->user_id,
            'status' => JobStatus::FAILED_DELIVERY,
            'rider_earning_kobo' => 0,
        ]);

        // Rider 1: 1 completed (unpaid 2500)
        Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $riders[1]->user_id,
            'status' => JobStatus::COMPLETED,
            'rider_earning_kobo' => 2500,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($admin)
            ->getJson('/admin/api/sections/riders')
            ->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            10,
            count($queries),
            'Expected batched rider aggregation without N+1 queries; saw '.count($queries).' queries.',
        );

        $rowsById = collect($response->json('rows'))->keyBy('id');
        $this->assertSame(2, $rowsById[$riders[0]->id]['completed_jobs']);
        $this->assertEquals(33.3, $rowsById[$riders[0]->id]['failure_rate']);
        $this->assertSame(4500, $rowsById[$riders[0]->id]['earnings_owed_kobo']);

        $this->assertSame(1, $rowsById[$riders[1]->id]['completed_jobs']);
        $this->assertEquals(0.0, $rowsById[$riders[1]->id]['failure_rate']);
        $this->assertSame(2500, $rowsById[$riders[1]->id]['earnings_owed_kobo']);

        $this->assertSame(0, $rowsById[$riders[2]->id]['completed_jobs']);
        $this->assertNull($rowsById[$riders[2]->id]['failure_rate']);
        $this->assertSame(0, $rowsById[$riders[2]->id]['earnings_owed_kobo']);
    }

    public function test_public_reference_data_and_app_content_are_cached_and_invalidated_on_write(): void
    {
        Cache::flush();

        $depot = Depot::factory()->create(['name' => 'Alpha Depot', 'is_active' => true]);
        $speed = SpeedTier::factory()->create(['name' => 'express', 'fee_kobo' => 50000, 'is_active' => true]);
        $size = SizeTier::factory()->create(['name' => 'medium', 'fee_kobo' => 20000, 'is_active' => true]);

        $this->getJson('/api/v1/depots')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public')
            ->assertJsonFragment(['name' => 'Alpha Depot']);
        $this->assertTrue(Cache::has(ReferenceDataController::CACHE_KEY_DEPOTS));

        $depot->update(['name' => 'Omega Depot']);
        $this->assertFalse(Cache::has(ReferenceDataController::CACHE_KEY_DEPOTS));
        $this->getJson('/api/v1/depots')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Omega Depot']);

        $this->getJson('/api/v1/options')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public')
            ->assertJsonFragment(['name' => 'express', 'fee_kobo' => 50000]);
        $this->assertTrue(Cache::has(ReferenceDataController::CACHE_KEY_OPTIONS));

        $speed->update(['fee_kobo' => 75000]);
        $this->assertFalse(Cache::has(ReferenceDataController::CACHE_KEY_OPTIONS));
        $this->getJson('/api/v1/options')
            ->assertOk()
            ->assertJsonFragment(['name' => 'express', 'fee_kobo' => 75000]);

        $size->update(['fee_kobo' => 35000]);
        $this->assertFalse(Cache::has(ReferenceDataController::CACHE_KEY_OPTIONS));
        $this->getJson('/api/v1/options')
            ->assertOk()
            ->assertJsonFragment(['name' => 'medium', 'fee_kobo' => 35000]);

        $this->getJson('/api/v1/app-content')->assertOk();
        $this->assertTrue(Cache::has(AppContentService::PUBLIC_CACHE_KEY));

        $defaults = config('app_content.defaults');
        $defaults['onboarding']['slides'][0]['title'] = 'Cached Flush Verified';
        Setting::query()->updateOrCreate(
            ['key' => AppContentService::SETTING_KEY],
            ['value' => json_encode([
                'draft' => $defaults,
                'published' => $defaults,
                'draft_version' => 2,
                'published_version' => 2,
                'published_at' => now()->toIso8601String(),
                'assets' => [],
            ], JSON_THROW_ON_ERROR)],
        );

        $this->assertFalse(Cache::has(AppContentService::PUBLIC_CACHE_KEY));
        $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('onboarding.slides.0.title', 'Cached Flush Verified');
    }
}
