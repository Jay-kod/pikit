<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Admin\BroadcastAnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BroadcastController extends Controller
{
    public function active(Request $request, BroadcastAnnouncementService $service): JsonResponse
    {
        $broadcast = $service->activeForUser($request->user());

        return response()->json([
            'broadcast' => $broadcast ? $service->serialize($broadcast) : null,
        ]);
    }
}
