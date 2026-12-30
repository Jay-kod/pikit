<?php

namespace App\Models;

use App\Http\Controllers\Api\V1\ReferenceDataController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Depot extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $flushCache = static fn () => Cache::forget(ReferenceDataController::CACHE_KEY_DEPOTS);
        static::saved($flushCache);
        static::deleted($flushCache);
    }

    protected $fillable = [
        'name',
        'city',
        'state',
        'address_text',
        'landmark',
        'lat',
        'lng',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}
