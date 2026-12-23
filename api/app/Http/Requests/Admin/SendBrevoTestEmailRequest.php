<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;

class SendBrevoTestEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::ADMIN && $this->user()?->status === UserStatus::ACTIVE;
    }

    public function rules(): array
    {
        return [
            'recipient_email' => ['required', 'email:rfc', 'max:254'],
        ];
    }
}
