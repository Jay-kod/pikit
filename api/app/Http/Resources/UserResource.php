<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'google_id' => $this->google_id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_url,
            'phone' => $this->phone,
            'role' => $this->role instanceof \App\Enums\UserRole ? $this->role->value : (string) $this->role,
            'status' => $this->status instanceof \App\Enums\UserStatus ? $this->status->value : (string) $this->status,
            'profile_completed_at' => $this->profile_completed_at?->toISOString(),
            'is_profile_complete' => $this->profile_completed_at !== null,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
