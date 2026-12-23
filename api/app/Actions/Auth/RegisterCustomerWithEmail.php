<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\NotificationService;

class RegisterCustomerWithEmail
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function execute(array $data): User
    {
        $user = new User([
            'google_id' => null,
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
        ]);
        $user->forceFill([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ])->save();

        $this->notifications->sendAccountCreatedWelcome($user, false);

        return $user->fresh();
    }
}
