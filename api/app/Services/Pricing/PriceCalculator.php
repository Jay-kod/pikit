<?php

namespace App\Services\Pricing;

use App\Enums\PriceLineType;
use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;

class PriceCalculator
{
    /**
     * Calculate straight-line distance in kilometers using the Haversine formula.
     */
    public function calculateDistanceKm(?float $lat1, ?float $lon1, ?float $lat2, ?float $lon2): float
    {
        if ($lat1 === null || $lon1 === null || $lat2 === null || $lon2 === null) {
            return 1.00; // Default minimum 1.0 km if coordinates are omitted
        }

        $earthRadiusKm = 6371.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        $distance = $earthRadiusKm * $c;

        return round(max(0.1, $distance), 2);
    }

    /**
     * Calculate price quote for a delivery job.
     *
     * @return array{
     *     distance_km: float,
     *     lines: list<array{type: string, label: string, amount_kobo: int}>,
     *     subtotal_kobo: int,
     *     total_kobo: int,
     *     commission_kobo: int,
     *     rider_earning_kobo: int,
     *     waiting_fee_rule: array{free_minutes: int, fee_per_10min_kobo: int}
     * }
     */
    public function quote(
        Depot $depot,
        SpeedTier $speedTier,
        SizeTier $sizeTier,
        ?float $dropoffLat = null,
        ?float $dropoffLng = null
    ): array {
        $distanceKm = $this->calculateDistanceKm(
            lat1: $depot->lat ? (float) $depot->lat : null,
            lon1: $depot->lng ? (float) $depot->lng : null,
            lat2: $dropoffLat,
            lon2: $dropoffLng
        );

        $lines = [];

        // 1. Base pickup fee
        $baseFeeKobo = (int) Setting::get('base_fee_kobo', 50000);
        $lines[] = [
            'type' => PriceLineType::BASE->value,
            'label' => 'Base Pickup Fee',
            'amount_kobo' => $baseFeeKobo,
        ];

        // 2. Distance fee from distance_bands
        $distanceBand = DistanceBand::query()
            ->where('min_km', '<=', $distanceKm)
            ->where('max_km', '>=', $distanceKm)
            ->first();

        if (! $distanceBand) {
            // Fallback to highest band if beyond max range
            $distanceBand = DistanceBand::query()->orderByDesc('max_km')->first();
        }

        $distanceFeeKobo = $distanceBand ? (int) $distanceBand->fee_kobo : 50000;
        $lines[] = [
            'type' => PriceLineType::DISTANCE->value,
            'label' => 'Distance Fee (' . number_format($distanceKm, 2) . ' km)',
            'amount_kobo' => $distanceFeeKobo,
        ];

        // 3. Speed tier fee
        $speedFeeKobo = (int) $speedTier->fee_kobo;
        $lines[] = [
            'type' => PriceLineType::SPEED->value,
            'label' => 'Speed Tier (' . ucfirst($speedTier->name) . ')',
            'amount_kobo' => $speedFeeKobo,
        ];

        // 4. Size tier fee
        $sizeFeeKobo = (int) $sizeTier->fee_kobo;
        $lines[] = [
            'type' => PriceLineType::SIZE->value,
            'label' => 'Size Tier (' . ucfirst($sizeTier->name) . ')',
            'amount_kobo' => $sizeFeeKobo,
        ];

        // Sum total kobo
        $totalKobo = $baseFeeKobo + $distanceFeeKobo + $speedFeeKobo + $sizeFeeKobo;

        // Commission calculation (fixed at payment confirmation)
        $commissionPercent = (int) Setting::get('commission_percent', 20);
        $commissionKobo = (int) round(($totalKobo * $commissionPercent) / 100);
        $riderEarningKobo = $totalKobo - $commissionKobo;

        // Waiting fee policy metadata
        $waitingRule = [
            'free_minutes' => (int) Setting::get('free_waiting_minutes', 15),
            'fee_per_10min_kobo' => (int) Setting::get('waiting_fee_per_10min_kobo', 20000),
        ];

        return [
            'distance_km' => $distanceKm,
            'lines' => $lines,
            'subtotal_kobo' => $totalKobo,
            'total_kobo' => $totalKobo,
            'commission_kobo' => $commissionKobo,
            'rider_earning_kobo' => $riderEarningKobo,
            'waiting_fee_rule' => $waitingRule,
        ];
    }
}
