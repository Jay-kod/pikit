<?php

namespace App\Notifications;

use App\Notifications\Channels\BrevoWelcomeEmailChannel;
use App\Services\IntegrationCredentialService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeAccountNotification extends Notification
{
    public function __construct(
        public readonly bool $isRider = false,
    ) {}

    public function via(object $notifiable): array
    {
        return app(IntegrationCredentialService::class)->brevoEmailConfigured()
            ? [BrevoWelcomeEmailChannel::class]
            : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Welcome to Pikit')
            ->greeting("Welcome aboard, {$notifiable->name}!");

        if ($this->isRider) {
            $message->line('Your Pikit rider account has been created. Sign in with your email and password, complete your email verification code, and wait for admin approval before going online.');
        } else {
            $message->line('Your Pikit account has been created. Sign in with your email and password, enter your 6-digit verification code, and start booking fast depot-to-door deliveries.');
        }

        return $message->line('Thank you for choosing Pikit.');
    }
}
