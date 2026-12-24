<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\SendBroadcastNotificationEmail;
use App\Models\BroadcastAnnouncement;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BroadcastAnnouncementService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{all: int, customers: int, riders: int}
     */
    public function audienceCounts(): array
    {
        return [
            'customers' => $this->audienceQuery('customers')->count(),
            'riders' => $this->audienceQuery('riders')->count(),
            'all' => $this->audienceQuery('all')->count(),
        ];
    }

    public function audienceQuery(string $audience): Builder
    {
        $query = User::query()->where('status', UserStatus::ACTIVE->value);

        return match ($audience) {
            'customers' => $query
                ->where('role', UserRole::CUSTOMER->value)
                ->whereDoesntHave('riderProfile'),
            'riders' => $query->where(function (Builder $builder): void {
                $builder
                    ->where('role', UserRole::RIDER->value)
                    ->orWhereHas('riderProfile');
            }),
            default => $query->whereIn('role', [UserRole::CUSTOMER->value, UserRole::RIDER->value]),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function publish(User $admin, array $data): BroadcastAnnouncement
    {
        $highlights = collect($data['highlights'] ?? [])
            ->map(fn ($item): string => trim((string) $item))
            ->filter(fn (string $item): bool => $item !== '')
            ->take(8)
            ->values()
            ->all();

        $type = (string) ($data['type'] ?? 'app_update');
        $audience = (string) ($data['audience'] ?? 'all');
        $title = trim((string) $data['title']);
        $summary = trim((string) $data['body']);
        $appVersion = $type === 'app_update'
            ? (filled($data['app_version'] ?? null) ? trim((string) $data['app_version']) : null)
            : null;
        $downloadUrl = filled($data['download_url'] ?? null) ? trim((string) $data['download_url']) : null;
        $showBanner = (bool) ($data['show_banner'] ?? true);
        $sendEmail = (bool) ($data['send_email'] ?? false);

        $notificationBody = $this->formatNotificationBody($summary, $highlights, $appVersion, $downloadUrl);
        $notificationData = array_filter([
            'event' => 'broadcast',
            'type' => $type,
            'app_version' => $appVersion,
            'summary' => $summary,
            'highlights' => $highlights,
            'download_url' => $downloadUrl,
        ], fn ($value): bool => $value !== null && $value !== []);

        $broadcast = DB::transaction(function () use (
            $admin,
            $type,
            $audience,
            $title,
            $summary,
            $highlights,
            $appVersion,
            $downloadUrl,
            $showBanner,
            $sendEmail,
        ): BroadcastAnnouncement {
            if ($showBanner && $type === 'app_update') {
                BroadcastAnnouncement::query()
                    ->where('is_active', true)
                    ->where('show_banner', true)
                    ->where('type', 'app_update')
                    ->where('audience', $audience)
                    ->update(['is_active' => false]);
            }

            return BroadcastAnnouncement::query()->create([
                'created_by' => $admin->id,
                'type' => $type,
                'audience' => $audience,
                'title' => $title,
                'body' => $summary,
                'highlights' => $highlights,
                'app_version' => $appVersion,
                'download_url' => $downloadUrl,
                'show_banner' => $showBanner,
                'is_active' => true,
                'send_email' => $sendEmail,
                'sent_at' => now(),
            ]);
        });

        $recipientsCount = 0;
        $pushDispatchedCount = 0;
        $payloadData = array_merge($notificationData, ['broadcast_id' => $broadcast->id]);

        $this->audienceQuery($audience)
            ->orderBy('id')
            ->chunkById(100, function ($users) use (
                $broadcast,
                $title,
                $notificationBody,
                $payloadData,
                $sendEmail,
                &$recipientsCount,
                &$pushDispatchedCount,
            ): void {
                foreach ($users as $recipient) {
                    $notificationId = $this->notifications->sendInAppNotification(
                        user: $recipient,
                        title: $title,
                        body: $notificationBody,
                        data: $payloadData,
                    );
                    $pushDispatchedCount += $this->notifications->sendPushNotification(
                        user: $recipient,
                        title: $title,
                        body: $notificationBody,
                        data: array_merge($payloadData, ['notification_id' => $notificationId]),
                    );

                    if ($sendEmail) {
                        SendBroadcastNotificationEmail::dispatch($recipient->id, $broadcast->id);
                    }

                    $recipientsCount++;
                }
            });

        $broadcast->forceFill([
            'recipients_count' => $recipientsCount,
            'push_dispatched_count' => $pushDispatchedCount,
        ])->save();

        $this->auditLogger->record($admin, 'broadcast.sent', $broadcast, null, [
            'type' => $broadcast->type,
            'audience' => $broadcast->audience,
            'app_version' => $broadcast->app_version,
            'recipients_count' => $recipientsCount,
            'push_dispatched_count' => $pushDispatchedCount,
            'send_email' => $sendEmail,
        ]);

        return $broadcast->fresh('creator:id,name');
    }

    public function deactivate(User $admin, BroadcastAnnouncement $broadcast): BroadcastAnnouncement
    {
        $before = ['is_active' => $broadcast->is_active];
        $broadcast->forceFill(['is_active' => false])->save();

        $this->auditLogger->record($admin, 'broadcast.deactivated', $broadcast, $before, [
            'is_active' => false,
        ]);

        return $broadcast->fresh('creator:id,name');
    }

    public function activeForUser(User $user): ?BroadcastAnnouncement
    {
        $audiences = $user->isRiderAccount()
            ? ['all', 'riders']
            : ['all', 'customers'];

        return BroadcastAnnouncement::query()
            ->where('is_active', true)
            ->where('show_banner', true)
            ->whereIn('audience', $audiences)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(BroadcastAnnouncement $broadcast): array
    {
        return [
            'id' => $broadcast->id,
            'type' => $broadcast->type,
            'audience' => $broadcast->audience,
            'title' => $broadcast->title,
            'body' => $broadcast->body,
            'highlights' => is_array($broadcast->highlights) ? $broadcast->highlights : [],
            'app_version' => $broadcast->app_version,
            'download_url' => $broadcast->download_url,
            'show_banner' => $broadcast->show_banner,
            'is_active' => $broadcast->is_active,
            'send_email' => $broadcast->send_email,
            'recipients_count' => $broadcast->recipients_count,
            'push_dispatched_count' => $broadcast->push_dispatched_count,
            'creator_name' => $broadcast->creator?->name ?? 'Administrator',
            'sent_at' => ($broadcast->sent_at ?? $broadcast->created_at)?->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, string>  $highlights
     */
    private function formatNotificationBody(
        string $summary,
        array $highlights,
        ?string $appVersion,
        ?string $downloadUrl,
    ): string {
        $parts = [$summary];

        if ($highlights !== []) {
            $bullets = array_map(fn (string $item): string => '• '.$item, $highlights);
            $parts[] = "What's new:\n".implode("\n", $bullets);
        }

        if ($downloadUrl !== null) {
            $label = $appVersion ? "Download v{$appVersion}" : 'Download update';
            $parts[] = "{$label}: {$downloadUrl}";
        }

        return implode("\n\n", $parts);
    }
}
