<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class VerifyDeliveryPin
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * Verify the 4-digit customer delivery PIN and complete the delivery transition.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, string $enteredPin, User $actor): Job
    {
        // 1. Job must be in ARRIVED status
        if ($job->status !== JobStatus::ARRIVED) {
            throw ValidationException::withMessages([
                'status' => ["Delivery PIN can only be verified when job is 'arrived', currently '{$job->status->value}'."],
            ]);
        }

        // 2. Check for max failed attempts lockout (capped at 3)
        if ($job->pin_attempts >= 3) {
            throw ValidationException::withMessages([
                'pin' => ['Delivery PIN verification is locked due to too many failed attempts. Please contact support.'],
            ]);
        }

        // 3. Compare PIN
        if ($job->delivery_pin !== $enteredPin) {
            $job->increment('pin_attempts');
            $remaining = 3 - $job->pin_attempts;

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'pin' => ['Incorrect delivery PIN. Job delivery PIN verification is now locked.'],
                ]);
            }

            throw ValidationException::withMessages([
                'pin' => ["Incorrect delivery PIN. {$remaining} attempt(s) remaining."],
            ]);
        }

        // 4. Success: transition to DELIVERED
        return $this->transitionJobStatus->execute(
            job: $job,
            toStatus: JobStatus::DELIVERED,
            actor: $actor,
            note: 'Delivery PIN verified by receiver'
        );
    }
}
