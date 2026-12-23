<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\EmailVerificationOtpNotification;
use App\Services\BrevoEmailService;

class BrevoEmailOtpChannel
{
    public function __construct(
        private readonly BrevoEmailService $brevoEmail,
    ) {}

    public function send(User $notifiable, EmailVerificationOtpNotification $notification): void
    {
        $this->brevoEmail->sendOtpVerificationEmail(
            $notifiable,
            $notification->code,
            $notification->expiresMinutes,
        );
    }
}
