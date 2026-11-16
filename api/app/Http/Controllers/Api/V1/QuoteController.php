<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pricing\QuoteRequest;
use App\Models\Depot;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Services\Pricing\PriceCalculator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class QuoteController extends Controller
{
    /**
     * Generate an itemized price quote for a delivery.
     */
    public function store(QuoteRequest $request, PriceCalculator $calculator): JsonResponse
    {
        $depot = Depot::findOrFail($request->validated('depot_id'));
        $speedTier = SpeedTier::findOrFail($request->validated('speed_tier_id'));
        $sizeTier = SizeTier::findOrFail($request->validated('size_tier_id'));

        $quote = $calculator->quote(
            depot: $depot,
            speedTier: $speedTier,
            sizeTier: $sizeTier,
            dropoffLat: $request->validated('dropoff_lat') ? (float) $request->validated('dropoff_lat') : null,
            dropoffLng: $request->validated('dropoff_lng') ? (float) $request->validated('dropoff_lng') : null
        );

        return response()->json($quote, Response::HTTP_OK);
    }
}
