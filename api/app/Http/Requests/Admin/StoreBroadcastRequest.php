<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreBroadcastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:app_update,announcement'],
            'audience' => ['required', 'string', 'in:all,customers,riders'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1200'],
            'highlights' => ['nullable', 'array', 'max:8'],
            'highlights.*' => ['string', 'max:180'],
            'app_version' => ['nullable', 'string', 'max:32', 'required_if:type,app_update'],
            'download_url' => ['nullable', 'url', 'max:500'],
            'show_banner' => ['sometimes', 'boolean'],
            'send_email' => ['sometimes', 'boolean'],
        ];
    }
}
