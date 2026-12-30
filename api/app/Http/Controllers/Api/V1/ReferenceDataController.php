<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepotResource;
use App\Http\Resources\SizeTierResource;
use App\Http\Resources\SpeedTierResource;
use App\Models\Depot;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ReferenceDataController extends Controller
{
    public const CACHE_KEY_DEPOTS = 'pikit:ref:active_depots';

    public const CACHE_KEY_OPTIONS = 'pikit:ref:active_options';

    /**
     * Get active pickup depots.
     */
    public function depots(): JsonResponse
    {
        $depots = Cache::remember(self::CACHE_KEY_DEPOTS, 300, static function () {
            return Depot::query()
                ->where('is_active', true)
                ->orderBy('city')
                ->orderBy('name')
                ->get();
        });

        return DepotResource::collection($depots)
            ->response()
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * Get speed and size options for requesting a delivery.
     */
    public function options(): JsonResponse
    {
        $options = Cache::remember(self::CACHE_KEY_OPTIONS, 300, static function (): array {
            return [
                'speed_tiers' => SpeedTier::query()->where('is_active', true)->get(),
                'size_tiers' => SizeTier::query()->where('is_active', true)->get(),
            ];
        });

        return response()->json([
            'speed_tiers' => SpeedTierResource::collection($options['speed_tiers']),
            'size_tiers' => SizeTierResource::collection($options['size_tiers']),
        ], Response::HTTP_OK)->header('Cache-Control', 'public, max-age=60');
    }
}
