<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

class AdminNotificationService
{
    public const array STATES = ['all', 'unread', 'read', 'attention'];

    public const array CATEGORIES = ['all', 'deliveries', 'reassignments', 'drafts', 'system'];

    private const array CRITICAL_STATUSES = [
        'failed_pickup',
        'failed_delivery',
        'disputed',
        'cancelled',
        'refunded',
    ];

    private const array SUCCESS_STATUSES = [
        'delivered',
        'completed',
    ];

    /**
     * @param  array{state?: string, category?: string, search?: string, page?: int, per_page?: int}  $filters
     * @return array<string, mixed>
     */
    public function listForAdmin(User $admin, array $filters = []): array
    {
        $rawState = $filters['state'] ?? 'all';
        $state = in_array($rawState, self::STATES, true)
            ? (string) $rawState
            : 'all';
        $rawCategory = $filters['category'] ?? 'all';
        $category = in_array($rawCategory, self::CATEGORIES, true)
            ? (string) $rawCategory
            : 'all';
        $search = trim((string) ($filters['search'] ?? ''));
        $perPage = max(10, min(100, (int) ($filters['per_page'] ?? 25)));
        $requestedPage = max(1, (int) ($filters['page'] ?? 1));

        $totalCount = $admin->notifications()->count();
        $unreadCount = $admin->unreadNotifications()->count();

        $serialized = $admin->notifications()
            ->latest()
            ->limit(300)
            ->get(['id', 'data', 'read_at', 'created_at'])
            ->map(fn (DatabaseNotification $notification): array => $this->serializeNotification($notification))
            ->values();

        $attentionCount = $serialized->where('needs_attention', true)->count();
        $categoryCounts = [
            'deliveries' => $serialized->where('category', 'deliveries')->count(),
            'reassignments' => $serialized->where('category', 'reassignments')->count(),
            'drafts' => $serialized->where('category', 'drafts')->count(),
            'system' => $serialized->where('category', 'system')->count(),
        ];

        $filtered = $this->applyFilters($serialized, $state, $category, $search)->values();
        $filteredTotal = $filtered->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $perPage));
        $currentPage = min($requestedPage, $lastPage);
        $rows = $filtered->forPage($currentPage, $perPage)->values();

        return [
            'title' => 'Notifications',
            'unread_count' => $unreadCount,
            'columns' => [
                ['key' => 'created_at', 'label' => 'When'],
                ['key' => 'title', 'label' => 'Update'],
                ['key' => 'body', 'label' => 'Details'],
                ['key' => 'actor', 'label' => 'Changed by'],
                ['key' => 'reason', 'label' => 'Reason'],
                ['key' => 'read_at', 'label' => 'Read'],
            ],
            'summary' => [
                'total' => $totalCount,
                'unread' => $unreadCount,
                'read' => max(0, $totalCount - $unreadCount),
                'attention' => $attentionCount,
                'categories' => $categoryCounts,
            ],
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $filteredTotal,
            ],
            'filters' => [
                'state' => $state,
                'category' => $category,
                'search' => $search,
            ],
            'rows' => $rows,
        ];
    }

    public function unreadCount(User $admin): int
    {
        return $admin->unreadNotifications()->count();
    }

    /**
     * @return array{id: string, read_at: ?string, unread_count: int}
     */
    public function markRead(User $admin, string $notificationId): array
    {
        $notification = $admin->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        $notification->markAsRead();

        return [
            'id' => $notification->id,
            'read_at' => $notification->read_at?->toISOString(),
            'unread_count' => $this->unreadCount($admin),
        ];
    }

    /**
     * @return array{id: string, read_at: null, unread_count: int}
     */
    public function markUnread(User $admin, string $notificationId): array
    {
        $notification = $admin->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        $notification->markAsUnread();

        return [
            'id' => $notification->id,
            'read_at' => null,
            'unread_count' => $this->unreadCount($admin),
        ];
    }

    /**
     * @return array{updated_count: int, unread_count: int}
     */
    public function markAllRead(User $admin, ?string $category = null): array
    {
        $normalizedCategory = $category && in_array($category, self::CATEGORIES, true)
            ? $category
            : 'all';

        if ($normalizedCategory === 'all') {
            $updatedCount = $admin->unreadNotifications()->update(['read_at' => now()]);
        } else {
            $matchingIds = $admin->unreadNotifications()
                ->get(['id', 'data'])
                ->filter(fn (DatabaseNotification $notification): bool => $this->resolveCategory(
                    is_array($notification->data['data'] ?? null) ? $notification->data['data'] : [],
                ) === $normalizedCategory)
                ->pluck('id');

            $updatedCount = $matchingIds->isEmpty()
                ? 0
                : $admin->unreadNotifications()->whereKey($matchingIds)->update(['read_at' => now()]);
        }

        return [
            'updated_count' => $updatedCount,
            'unread_count' => $this->unreadCount($admin),
        ];
    }

    /**
     * @return array{id: string, deleted: bool, unread_count: int}
     */
    public function delete(User $admin, string $notificationId): array
    {
        $notification = $admin->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        $notification->delete();

        return [
            'id' => $notificationId,
            'deleted' => true,
            'unread_count' => $this->unreadCount($admin),
        ];
    }

    /**
     * @return array{deleted_count: int, unread_count: int}
     */
    public function clearRead(User $admin): array
    {
        $deletedCount = $admin->readNotifications()->delete();

        return [
            'deleted_count' => $deletedCount,
            'unread_count' => $this->unreadCount($admin),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeNotification(DatabaseNotification $notification): array
    {
        $payload = is_array($notification->data) ? $notification->data : [];
        $meta = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $event = is_string($meta['event'] ?? null) ? $meta['event'] : null;
        $status = is_string($meta['status'] ?? null) ? $meta['status'] : null;
        $fromStatus = is_string($meta['from_status'] ?? null) ? $meta['from_status'] : null;
        $category = $this->resolveCategory($meta);
        [$severity, $needsAttention] = $this->resolveSeverity($event, $status);

        $jobId = isset($meta['job_id']) && is_numeric($meta['job_id']) ? (int) $meta['job_id'] : null;
        $customerId = isset($meta['customer_id']) && is_numeric($meta['customer_id']) ? (int) $meta['customer_id'] : null;
        $draftId = isset($meta['draft_id']) && is_numeric($meta['draft_id']) ? (int) $meta['draft_id'] : null;
        $reference = is_string($meta['reference'] ?? null) && $meta['reference'] !== '' ? $meta['reference'] : null;

        return [
            'id' => $notification->id,
            'created_at' => $notification->created_at?->toIso8601String(),
            'title' => (string) ($payload['title'] ?? 'Pikit update'),
            'body' => (string) ($payload['body'] ?? ''),
            'actor' => (string) ($meta['actor_name'] ?? 'System'),
            'reason' => (string) ($meta['reason'] ?? ''),
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_read' => $notification->read_at !== null,
            'event' => $event,
            'category' => $category,
            'severity' => $severity,
            'needs_attention' => $needsAttention,
            'status' => $status,
            'from_status' => $fromStatus,
            'job_id' => $jobId,
            'reference' => $reference,
            'customer_id' => $customerId,
            'draft_id' => $draftId,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function resolveCategory(array $meta): string
    {
        $event = is_string($meta['event'] ?? null) ? $meta['event'] : '';

        if ($event === 'job_rider_reassigned') {
            return 'reassignments';
        }

        if (str_starts_with($event, 'job_draft_')) {
            return 'drafts';
        }

        if ($event === 'job_status_changed' || (isset($meta['job_id']) && is_numeric($meta['job_id']))) {
            return 'deliveries';
        }

        return 'system';
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function resolveSeverity(?string $event, ?string $status): array
    {
        if ($event === 'system_incident') {
            return ['critical', true];
        }

        if ($status !== null && in_array($status, self::CRITICAL_STATUSES, true)) {
            return ['critical', true];
        }

        if ($event === 'job_rider_reassigned' || $status === 'paid') {
            return ['warning', true];
        }

        if ($status !== null && in_array($status, self::SUCCESS_STATUSES, true)) {
            return ['success', false];
        }

        return ['info', false];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function applyFilters(Collection $items, string $state, string $category, string $search): Collection
    {
        $filtered = match ($state) {
            'unread' => $items->where('is_read', false),
            'read' => $items->where('is_read', true),
            'attention' => $items->where('needs_attention', true),
            default => $items,
        };

        if ($category !== 'all') {
            $filtered = $filtered->where('category', $category);
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(function (array $item) use ($needle): bool {
                $haystack = implode(' ', array_filter([
                    $item['title'] ?? '',
                    $item['body'] ?? '',
                    $item['actor'] ?? '',
                    $item['reason'] ?? '',
                    $item['reference'] ?? '',
                    $item['status'] ?? '',
                    $item['category'] ?? '',
                ]));

                return str_contains(mb_strtolower($haystack), $needle);
            });
        }

        return $filtered;
    }
}
