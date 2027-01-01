<?php

namespace App\Models;

use App\Services\AppContentService;
use App\Services\Security\SessionTimeoutService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $flushCache = static function (self $setting): void {
            if ($setting->key === AppContentService::SETTING_KEY) {
                Cache::forget(AppContentService::PUBLIC_CACHE_KEY);
            } elseif (str_starts_with($setting->key, 'security.session_timeout.')) {
                Cache::forget(SessionTimeoutService::CACHE_KEY);
            }
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Get a setting by key with an optional default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting !== null ? $setting->value : $default;
    }

    /**
     * Set a setting by key.
     */
    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value]
        );
    }
}
