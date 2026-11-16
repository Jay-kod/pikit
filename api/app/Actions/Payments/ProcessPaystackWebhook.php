<?php

namespace App\Actions\Payments;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\PaystackService;
use Illuminate\Support\Facades\DB;

class ProcessPaystackWebhook
{
    public function __construct(
        protected PaystackService $paystack,
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * Verify signature, ensure idempotency, and process incoming Paystack webhook.
     *
     * @return array{status: string, message: string}
     */
    public function execute(array $payload, string $rawPayload, ?string $signature): array
    {
        // 1. Verify HMAC SHA512 signature
        if (! $this->paystack->verifySignature($rawPayload, $signature)) {
            abort(400, 'Invalid webhook signature');
        }

        $event = $payload['event'] ?? null;
        $data = $payload['data'] ?? [];
        $reference = $data['reference'] ?? null;

        // 2. Idempotency check via WebhookEvent
        $eventKey = 'paystack_' . $event . '_' . ($data['id'] ?? $reference ?? md5($rawPayload));

        if (WebhookEvent::where('event_key', $eventKey)->exists()) {
            return [
                'status' => 'duplicate',
                'message' => 'Event already processed',
            ];
        }

        return DB::transaction(function () use ($eventKey, $payload, $event, $data, $reference) {
            WebhookEvent::create([
                'provider' => 'paystack',
                'event_key' => $eventKey,
                'payload' => $payload,
                'processed_at' => now(),
            ]);

            // 3. Process successful charge
            if ($event === 'charge.success' && $reference) {
                $payment = Payment::where('reference', $reference)->first();

                if (! $payment) {
                    return [
                        'status' => 'ignored',
                        'message' => "Payment reference '{$reference}' not found.",
                    ];
                }

                $paidAmount = (int) ($data['amount'] ?? 0);

                // Amount verification
                if ($paidAmount < $payment->amount_kobo) {
                    $payment->status = PaymentStatus::FAILED;
                    $payment->save();

                    return [
                        'status' => 'underpaid',
                        'message' => 'Paid amount is less than expected.',
                    ];
                }

                // Update payment record
                $payment->status = PaymentStatus::SUCCESS;
                $payment->paid_at = now();
                $payment->channel = $data['channel'] ?? 'card';
                $payment->save();

                // Advance job status from awaiting_payment to paid
                $job = $payment->job;
                if ($job && $job->status === JobStatus::AWAITING_PAYMENT) {
                    $this->transitionJobStatus->execute(
                        job: $job,
                        toStatus: JobStatus::PAID,
                        actor: $payment->user,
                        note: "Payment confirmed via Paystack ({$reference})"
                    );
                }

                return [
                    'status' => 'success',
                    'message' => 'Payment processed and job updated to paid.',
                ];
            }

            return [
                'status' => 'ignored',
                'message' => "Event '{$event}' acknowledged.",
            ];
        });
    }
}
