<?php

namespace App\Http\Requests\Jobs;

use App\Models\Job;
use Illuminate\Foundation\Http\FormRequest;

class CreateJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Job::class);
    }

    public function rules(): array
    {
        return [
            'depot_id' => ['required', 'integer', 'exists:depots,id'],
            'waybill_number' => ['nullable', 'string', 'max:50'],
            'goods_description' => ['required', 'string', 'max:1000'],
            'size_tier_id' => ['required', 'integer', 'exists:size_tiers,id'],
            'speed_tier_id' => ['required', 'integer', 'exists:speed_tiers,id'],
            'collector_name' => ['required', 'string', 'max:255'],
            'collector_phone' => ['required', 'string', 'max:20'],
            'collector_note' => ['nullable', 'string', 'max:500'],
            'dropoff_address' => ['required', 'string', 'max:255'],
            'dropoff_landmark' => ['required', 'string', 'max:255'],
            'dropoff_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'receiver_name' => ['required', 'string', 'max:255'],
            'receiver_phone' => ['required', 'string', 'max:20'],
        ];
    }
}
