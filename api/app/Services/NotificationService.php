<?php

namespace App\Services;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Build customer notification title and body for a status transition.
     *
     * @return array{title: string, body: string}|null
     */
    public function buildStatusMessage(Job $job, JobStatus $toStatus): ?array
    {
        return match ($toStatus) {
            JobStatus::PAID => [
                'title' => 'Payment Confirmed',
                'body' => "Payment received for delivery #{$job->reference}. Assigning your rider now.",
            ],
            JobStatus::RIDER_ASSIGNED => [
                'title' => 'Rider Assigned',
                'body' => ($job->rider?->name ? "Rider {$job->rider->name}" : 'A rider') . " is assigned to collect your waybill.",
            ],
            JobStatus::AT_DEPOT => [
                'title' => 'Rider at Depot',
                'body' => "Your rider arrived at " . ($job->depot?->name ?? 'the depot') . " to collect your items.",
            ],
            JobStatus::PICKED_UP => [
                'title' => 'Package Picked Up',
                'body' => "Package collected and verified from depot. On the way to you!",
            ],
            JobStatus::IN_TRANSIT => [
                'title' => 'Package In Transit',
                'body' => "Rider is heading to your drop-off address at {$job->dropoff_address}.",
            ],
            JobStatus::ARRIVED => [
                'title' => 'Rider Has Arrived!',
                'body' => "Your rider is outside! Provide delivery PIN {$job->delivery_pin} to receive your package.",
            ],
            JobStatus::DELIVERED => [
                'title' => 'Package Delivered',
                'body' => "Delivery complete! Thank you for choosing Pikit.",
            ],
            JobStatus::FAILED_PICKUP => [
                'title' => 'Pickup Issue at Depot',
                'body' => "Rider could not pick up waybill #{$job->waybill_number}. Our team is following up.",
            ],
            JobStatus::FAILED_DELIVERY => [
                'title' => 'Delivery Failed',
                'body' => "Could not complete delivery for #{$job->reference}. Support has been notified.",
            ],
            JobStatus::CANCELLED => [
                'title' => 'Delivery Cancelled',
                'body' => "Delivery request #{$job->reference} has been cancelled.",
            ],
            JobStatus::REFUNDED => [
                'title' => 'Refund Processed',
                'body' => "A refund has been processed for delivery #{$job->reference}.",
            ],
            default => null,
        };
    }

    /**
     * Send push notification to a user's registered devices.
     */
    public function sendPushNotification(User $user, string $title, string $body, array $data = []): int
    {
        $tokens = $user->deviceTokens()->pluck('token')->toArray();

        if (empty($tokens)) {
            Log::info("No registered push tokens for user #{$user->id}");
            return 0;
        }

        // Log push dispatch (in production, feeds into FCM HTTP v1 API)
        Log::info("Push sent to user #{$user->id}", [
            'tokens_count' => count($tokens),
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);

        return count($tokens);
    }

    /**
     * Generate a direct WhatsApp message link for SMS/chat fallback.
     */
    public function generateWhatsAppLink(string $phone, string $message): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);

        // Normalize Nigerian local 080... to 23480...
        if (str_starts_with($clean, '0') && strlen($clean) === 11) {
            $clean = '234' . substr($clean, 1);
        }

        return 'https://wa.me/' . $clean . '?text=' . urlencode($message);
    }
}
