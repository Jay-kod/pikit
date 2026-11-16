<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Models\Depot;
use App\Models\Job;
use App\Models\JobPriceLine;
use App\Models\JobStatusHistory;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Services\Pricing\PriceCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateJob
{
    public function __construct(
        protected PriceCalculator $priceCalculator
    ) {}

    /**
     * Create a new pickup and delivery job request.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $customer, array $data): Job
    {
        return DB::transaction(function () use ($customer, $data) {
            $depot = Depot::findOrFail($data['depot_id']);
            $speedTier = SpeedTier::findOrFail($data['speed_tier_id']);
            $sizeTier = SizeTier::findOrFail($data['size_tier_id']);

            $dropoffLat = isset($data['dropoff_lat']) ? (float) $data['dropoff_lat'] : null;
            $dropoffLng = isset($data['dropoff_lng']) ? (float) $data['dropoff_lng'] : null;

            // Recalculate price server-side (never trust client prices)
            $quote = $this->priceCalculator->quote(
                depot: $depot,
                speedTier: $speedTier,
                sizeTier: $sizeTier,
                dropoffLat: $dropoffLat,
                dropoffLng: $dropoffLng
            );

            // Generate unique human-friendly reference: PKT-XXXXX
            do {
                $reference = 'PKT-' . strtoupper(Str::random(5));
            } while (Job::where('reference', $reference)->exists());

            // Generate random 4-digit PIN (encrypted at rest by Model cast)
            $deliveryPin = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

            $job = new Job([
                'reference' => $reference,
                'customer_id' => $customer->id,
                'depot_id' => $depot->id,
                'waybill_number' => $data['waybill_number'] ?? null,
                'goods_description' => $data['goods_description'],
                'size_tier_id' => $sizeTier->id,
                'speed_tier_id' => $speedTier->id,
                'collector_name' => $data['collector_name'],
                'collector_phone' => $data['collector_phone'],
                'collector_note' => $data['collector_note'] ?? null,
                'dropoff_address' => $data['dropoff_address'],
                'dropoff_landmark' => $data['dropoff_landmark'],
                'dropoff_lat' => $dropoffLat,
                'dropoff_lng' => $dropoffLng,
                'receiver_name' => $data['receiver_name'],
                'receiver_phone' => $data['receiver_phone'],
                'distance_km' => $quote['distance_km'],
                'subtotal_kobo' => $quote['subtotal_kobo'],
                'total_kobo' => $quote['total_kobo'],
                'commission_kobo' => $quote['commission_kobo'],
                'rider_earning_kobo' => $quote['rider_earning_kobo'],
                'delivery_pin' => $deliveryPin,
                'pin_attempts' => 0,
            ]);

            // Status transitions only through action classes
            $job->status = JobStatus::AWAITING_PAYMENT;
            $job->save();

            // Persist itemized price lines
            foreach ($quote['lines'] as $line) {
                JobPriceLine::create([
                    'job_id' => $job->id,
                    'type' => $line['type'],
                    'label' => $line['label'],
                    'amount_kobo' => $line['amount_kobo'],
                ]);
            }

            // Write status history audit trail
            JobStatusHistory::create([
                'job_id' => $job->id,
                'from_status' => null,
                'to_status' => JobStatus::AWAITING_PAYMENT,
                'actor_id' => $customer->id,
                'note' => 'Job created, awaiting payment',
                'created_at' => now(),
            ]);

            // Fire event
            event(new JobStatusChanged(
                job: $job,
                fromStatus: null,
                toStatus: JobStatus::AWAITING_PAYMENT,
                actor: $customer,
                note: 'Job created'
            ));

            return $job->load(['depot', 'speedTier', 'sizeTier', 'priceLines', 'statusHistory']);
        });
    }
}
