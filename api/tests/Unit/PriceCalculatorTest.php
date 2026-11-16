<?php

namespace Tests\Unit;

use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Services\Pricing\PriceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected PriceCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new PriceCalculator();

        // Seed necessary pricing settings and tiers for unit testing
        Setting::set('base_fee_kobo', '50000');
        Setting::set('commission_percent', '20');
        Setting::set('free_waiting_minutes', '15');
        Setting::set('waiting_fee_per_10min_kobo', '20000');

        DistanceBand::create(['min_km' => 0.00, 'max_km' => 3.00, 'fee_kobo' => 50000]);
        DistanceBand::create(['min_km' => 3.01, 'max_km' => 7.00, 'fee_kobo' => 100000]);
        DistanceBand::create(['min_km' => 7.01, 'max_km' => 15.00, 'fee_kobo' => 180000]);
    }

    public function test_haversine_distance_calculation(): void
    {
        // Distance between two points in Keffi
        $lat1 = 8.8471;
        $lon1 = 7.8735;
        $lat2 = 8.8623;
        $lon2 = 7.8812;

        $distance = $this->calculator->calculateDistanceKm($lat1, $lon1, $lat2, $lon2);

        $this->assertGreaterThan(1.0, $distance);
        $this->assertLessThan(4.0, $distance);
    }

    public function test_price_calculation_sums_kobo_lines_accurately(): void
    {
        $depot = Depot::create([
            'name' => 'Keffi Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Bridge',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $speedTier = SpeedTier::create([
            'name' => 'express',
            'fee_kobo' => 50000,
            'sla_minutes' => 60,
            'is_active' => true,
        ]);

        $sizeTier = SizeTier::create([
            'name' => 'medium',
            'fee_kobo' => 30000,
            'description' => 'Carton',
            'is_active' => true,
        ]);

        // Drop-off 2 km away (within 0-3km band = 50,000 kobo)
        $quote = $this->calculator->quote(
            depot: $depot,
            speedTier: $speedTier,
            sizeTier: $sizeTier,
            dropoffLat: 8.8550,
            dropoffLng: 7.8750
        );

        // Expected: Base (50,000) + Distance 0-3km (50,000) + Express (50,000) + Medium (30,000) = 180,000 kobo
        $this->assertEquals(180000, $quote['total_kobo']);
        $this->assertEquals(180000, $quote['subtotal_kobo']);
        $this->assertCount(4, $quote['lines']);

        // 20% commission of 180,000 = 36,000 kobo
        $this->assertEquals(36000, $quote['commission_kobo']);
        // 80% rider earning of 180,000 = 144,000 kobo
        $this->assertEquals(144000, $quote['rider_earning_kobo']);
        $this->assertEquals($quote['total_kobo'], $quote['commission_kobo'] + $quote['rider_earning_kobo']);

        // Waiting fee rule
        $this->assertEquals(15, $quote['waiting_fee_rule']['free_minutes']);
        $this->assertEquals(20000, $quote['waiting_fee_rule']['fee_per_10min_kobo']);
    }
}
