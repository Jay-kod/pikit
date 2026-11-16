<?php

namespace App\Actions\Riders;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveRider
{
    /**
     * Admin approval of a pending rider application.
     *
     * @throws ValidationException
     */
    public function execute(Rider $rider, User $admin): Rider
    {
        if ($rider->status === RiderStatus::APPROVED) {
            throw ValidationException::withMessages([
                'rider' => ['This rider is already approved.'],
            ]);
        }

        return DB::transaction(function () use ($rider, $admin) {
            $rider->status = RiderStatus::APPROVED;
            $rider->approved_at = now();
            $rider->approved_by = $admin->id;
            $rider->save();

            // Set user role to rider
            $user = $rider->user;
            $user->role = UserRole::RIDER;
            $user->save();

            return $rider->load(['user', 'approver']);
        });
    }
}
