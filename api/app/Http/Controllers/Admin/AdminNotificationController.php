<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\MarkAllNotificationsReadRequest;
use App\Services\Admin\AdminNotificationService;
use App\Services\Admin\DashboardMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminNotificationController
{
    public function __construct(
        private readonly AdminNotificationService $notifications,
        private readonly DashboardMetrics $metrics,
    ) {}

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $this->notifications->unreadCount($request->user()),
            'unassigned_jobs_count' => $this->metrics->unassignedPaidJobCount(),
            'open_incidents_count' => app(\App\Services\Admin\IncidentTrackerService::class)->openCount(),
        ])->header('Cache-Control', 'no-store');
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        return response()->json(
            $this->notifications->markRead($request->user(), $notificationId),
        );
    }

    public function markUnread(Request $request, string $notificationId): JsonResponse
    {
        return response()->json(
            $this->notifications->markUnread($request->user(), $notificationId),
        );
    }

    public function markAllRead(MarkAllNotificationsReadRequest $request): JsonResponse
    {
        return response()->json(
            $this->notifications->markAllRead(
                $request->user(),
                $request->validated('category'),
            ),
        );
    }

    public function destroy(Request $request, string $notificationId): JsonResponse
    {
        return response()->json(
            $this->notifications->delete($request->user(), $notificationId),
        );
    }

    public function clearRead(Request $request): JsonResponse
    {
        return response()->json(
            $this->notifications->clearRead($request->user()),
        );
    }
}
