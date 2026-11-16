<?php

namespace App\Actions\Payments;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessRefund
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * Process an admin refund for a paid, failed, or cancelled delivery job.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, User $admin, string $reason, ?int $amountKobo = null): Refund
    {
        // 1. Must be executed by an Admin
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can process refunds.'],
            ]);
        }

        // 2. Job state must allow transition to REFUNDED
        if (! $job->status->canTransitionTo(JobStatus::REFUNDED)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot process a refund for a job in status '{$job->status->value}'."],
            ]);
        }

        // 3. Locate successful payment
        $payment = $job->payments()
            ->where('status', PaymentStatus::SUCCESS)
            ->latest('id')
            ->first();

        if (! $payment) {
            throw ValidationException::withMessages([
                'payment' => ['Cannot refund a job that has no confirmed successful payment.'],
            ]);
        }

        // 4. Validate refund amount
        $refundAmount = $amountKobo ?? $payment->amount_kobo;

        if ($refundAmount <= 0 || $refundAmount > $payment->amount_kobo) {
            throw ValidationException::withMessages([
                'amount' => ['Refund amount must be between 1 kobo and the original payment total.'],
            ]);
        }

        return DB::transaction(function () use ($job, $payment, $admin, $reason, $refundAmount) {
            $refund = Refund::create([
                'job_id' => $job->id,
                'payment_id' => $payment->id,
                'amount_kobo' => $refundAmount,
                'reason' => $reason,
                'status' => 'processed',
                'provider_reference' => $payment->reference,
                'created_by' => $admin->id,
            ]);

            if ($refundAmount === $payment->amount_kobo) {
                $payment->status = PaymentStatus::REFUNDED;
                $payment->save();
            }

            $formattedNgn = number_format($refundAmount / 100, 2);
            $this->transitionJobStatus->execute(
                job: $job,
                toStatus: JobStatus::REFUNDED,
                actor: $admin,
                note: "Refund of NGN {$formattedNgn} processed: {$reason}"
            );

            return $refund->load(['job', 'payment', 'creator']);
        });
    }
}
