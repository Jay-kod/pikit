<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\WelcomeAccountNotification;
use App\Services\BrevoEmailService;

class BrevoWelcomeEmailChannel
{
    public function __construct(
        private readonly BrevoEmailService $brevoEmail,
    ) {}

    public function send(User $notifiable, WelcomeAccountNotification $notification): void
    {
        $this->brevoEmail->sendWelcomeEmail($notifiable, $notification->isRider);
    }
}
