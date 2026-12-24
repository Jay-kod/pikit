<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBroadcastRequest;
use App\Models\BroadcastAnnouncement;
use App\Services\Admin\BroadcastAnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBroadcastController extends Controller
{
    public function store(
        StoreBroadcastRequest $request,
        BroadcastAnnouncementService $service,
    ): JsonResponse {
        $broadcast = $service->publish($request->user(), $request->validated());

        return response()->json([
            'message' => "Alert sent to {$broadcast->recipients_count} account(s).",
            'broadcast' => $service->serialize($broadcast),
        ], 201);
    }

    public function deactivate(
        Request $request,
        BroadcastAnnouncement $broadcast,
        BroadcastAnnouncementService $service,
    ): JsonResponse {
        $updated = $service->deactivate($request->user(), $broadcast);

        return response()->json([
            'message' => 'Broadcast banner deactivated.',
            'broadcast' => $service->serialize($updated),
        ]);
    }
}
