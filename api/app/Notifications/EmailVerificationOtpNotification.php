<?php

namespace App\Notifications;

use App\Notifications\Channels\BrevoEmailOtpChannel;
use App\Services\IntegrationCredentialService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationOtpNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly int $expiresMinutes = 10,
    ) {}

    public function via(object $notifiable): array
    {
        return app(IntegrationCredentialService::class)->brevoEmailConfigured()
            ? [BrevoEmailOtpChannel::class]
            : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Pikit verification code')
            ->line('Enter this 6-digit verification code in Pikit to verify your email address:')
            ->line($this->code)
            ->line("This code expires in {$this->expiresMinutes} minutes.");
    }
}
