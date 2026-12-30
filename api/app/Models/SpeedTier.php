<?php

namespace App\Models;

use App\Http\Controllers\Api\V1\ReferenceDataController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class SpeedTier extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $flushCache = static fn () => Cache::forget(ReferenceDataController::CACHE_KEY_OPTIONS);
        static::saved($flushCache);
        static::deleted($flushCache);
    }

    protected $fillable = [
        'name',
        'fee_kobo',
        'sla_minutes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'fee_kobo' => 'integer',
            'sla_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}
