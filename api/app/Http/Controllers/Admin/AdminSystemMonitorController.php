<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SystemMonitorService;
use App\Services\Security\SessionTimeoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSystemMonitorController extends Controller
{
    public function show(SystemMonitorService $monitor): JsonResponse
    {
        return response()->json($monitor->snapshot());
    }

    public function maintenance(Request $request, string $action, SystemMonitorService $monitor): JsonResponse
    {
        return response()->json($monitor->runMaintenance($action, $request->user()));
    }

    public function updateSessionTimeouts(Request $request, SessionTimeoutService $timeouts): JsonResponse
    {
        $validated = $request->validate([
            'admin_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'customer_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'rider_minutes' => ['required', 'integer', 'min:10', 'max:720'],
        ]);

        $updated = $timeouts->update($validated, $request->user());

        return response()->json([
            'message' => 'Session idle timeouts updated successfully.',
            'session_timeouts' => $updated,
        ]);
    }
}
