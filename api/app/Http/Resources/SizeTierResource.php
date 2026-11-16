<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SizeTierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'fee_kobo' => (int) $this->fee_kobo,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
