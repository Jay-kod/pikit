<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SizeTier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'fee_kobo',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'fee_kobo' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}
