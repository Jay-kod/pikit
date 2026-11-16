<?php

namespace Tests\Feature\Pricing;

use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('base_fee_kobo', '50000');
        Setting::set('commission_percent', '20');
        Setting::set('free_waiting_minutes', '15');
        Setting::set('waiting_fee_per_10min_kobo', '20000');

        DistanceBand::create(['min_km' => 0.00, 'max_km' => 5.00, 'fee_kobo' => 50000]);
        DistanceBand::create(['min_km' => 5.01, 'max_km' => 15.00, 'fee_kobo' => 120000]);
    }

    public function test_can_list_active_depots(): void
    {
        Depot::create([
            'name' => 'Active Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Main Road',
            'landmark' => 'Roundabout',
            'is_active' => true,
        ]);

        Depot::create([
            'name' => 'Inactive Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Old Road',
            'landmark' => 'Gate',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/depots');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active Depot');
    }

    public function test_can_list_speed_and_size_options(): void
    {
        SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Parcel',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/options');

        $response->assertOk()
            ->assertJsonStructure([
                'speed_tiers' => [
                    '*' => ['id', 'name', 'fee_kobo', 'sla_minutes', 'is_active'],
                ],
                'size_tiers' => [
                    '*' => ['id', 'name', 'fee_kobo', 'description', 'is_active'],
                ],
            ]);
    }

    public function test_quote_endpoint_validates_required_fields(): void
    {
        $response = $this->postJson('/api/v1/quotes', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['depot_id', 'speed_tier_id', 'size_tier_id']);
    }

    public function test_quote_endpoint_returns_itemized_price_lines(): void
    {
        $depot = Depot::create([
            'name' => 'Keffi Motor Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Flyover',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $speed = SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        $size = SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Document',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/quotes', [
            'depot_id' => $depot->id,
            'speed_tier_id' => $speed->id,
            'size_tier_id' => $size->id,
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'distance_km',
                'lines' => [
                    '*' => ['type', 'label', 'amount_kobo'],
                ],
                'subtotal_kobo',
                'total_kobo',
                'commission_kobo',
                'rider_earning_kobo',
                'waiting_fee_rule' => ['free_minutes', 'fee_per_10min_kobo'],
            ])
            ->assertJson([
                'subtotal_kobo' => 100000, // 50,000 base + 50,000 distance + 0 speed + 0 size
                'total_kobo' => 100000,
            ]);
    }
}
