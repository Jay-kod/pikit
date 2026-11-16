<?php

namespace App\Listeners;

use App\Events\JobStatusChanged;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendJobStatusNotification implements ShouldQueue
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the event and notify the customer of important status updates.
     */
    public function handle(JobStatusChanged $event): void
    {
        $job = $event->job->loadMissing(['customer', 'rider', 'depot']);
        $customer = $job->customer;

        if (! $customer) {
            return;
        }

        $message = $this->notificationService->buildStatusMessage($job, $event->toStatus);

        if ($message) {
            $this->notificationService->sendPushNotification(
                user: $customer,
                title: $message['title'],
                body: $message['body'],
                data: [
                    'job_id' => (string) $job->id,
                    'reference' => $job->reference,
                    'status' => $event->toStatus->value,
                ]
            );
        }
    }
}
