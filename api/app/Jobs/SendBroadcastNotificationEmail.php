<?php

namespace App\Jobs;

use App\Models\BroadcastAnnouncement;
use App\Models\User;
use App\Services\BrevoEmailService;
use App\Services\IntegrationCredentialService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendBroadcastNotificationEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly int $userId,
        public readonly int $broadcastId,
    ) {}

    public function handle(
        BrevoEmailService $brevoEmail,
        IntegrationCredentialService $credentials,
    ): void {
        if (! $credentials->brevoEmailConfigured()) {
            Log::info('Broadcast email skipped because Brevo email settings are not configured.', [
                'user_id' => $this->userId,
                'broadcast_id' => $this->broadcastId,
            ]);

            return;
        }

        $user = User::query()->find($this->userId);
        $broadcast = BroadcastAnnouncement::query()->find($this->broadcastId);

        if (! $user || ! $broadcast || blank($user->email)) {
            return;
        }

        $brevoEmail->sendBroadcastEmail(
            user: $user,
            title: $broadcast->title,
            body: $broadcast->body,
            highlights: is_array($broadcast->highlights) ? $broadcast->highlights : [],
            appVersion: $broadcast->app_version,
            downloadUrl: $broadcast->download_url,
        );
    }
}
