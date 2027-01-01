<?php

namespace App\Services\Security;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\Cache;

class SessionTimeoutService
{
    public const CACHE_KEY = 'pikit:security:session_timeouts';

    public const KEY_ADMIN = 'security.session_timeout.admin_minutes';

    public const KEY_CUSTOMER = 'security.session_timeout.customer_minutes';

    public const KEY_RIDER = 'security.session_timeout.rider_minutes';

    public const DEFAULT_ADMIN_MINUTES = 15;

    public const DEFAULT_CUSTOMER_MINUTES = 30;

    public const DEFAULT_RIDER_MINUTES = 60;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{admin_minutes: int, customer_minutes: int, rider_minutes: int}
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function (): array {
            $rows = Setting::query()
                ->whereIn('key', [self::KEY_ADMIN, self::KEY_CUSTOMER, self::KEY_RIDER])
                ->pluck('value', 'key');

            return [
                'admin_minutes' => $this->clamp(
                    $rows->get(self::KEY_ADMIN, self::DEFAULT_ADMIN_MINUTES),
                    5,
                    240,
                    self::DEFAULT_ADMIN_MINUTES,
                ),
                'customer_minutes' => $this->clamp(
                    $rows->get(self::KEY_CUSTOMER, self::DEFAULT_CUSTOMER_MINUTES),
                    5,
                    480,
                    self::DEFAULT_CUSTOMER_MINUTES,
                ),
                'rider_minutes' => $this->clamp(
                    $rows->get(self::KEY_RIDER, self::DEFAULT_RIDER_MINUTES),
                    10,
                    720,
                    self::DEFAULT_RIDER_MINUTES,
                ),
            ];
        });
    }

    public function forRole(?UserRole $role): int
    {
        $all = $this->all();

        return match ($role) {
            UserRole::ADMIN => $all['admin_minutes'],
            UserRole::RIDER => $all['rider_minutes'],
            default => $all['customer_minutes'],
        };
    }

    public function forUser(User $user): int
    {
        $role = $user->role instanceof UserRole
            ? $user->role
            : UserRole::tryFrom((string) $user->role);

        if ($role === UserRole::ADMIN) {
            return $this->forRole(UserRole::ADMIN);
        }

        if ($role === UserRole::RIDER) {
            return $this->forRole(UserRole::RIDER);
        }

        $hasRiderProfile = $user->relationLoaded('riderProfile')
            ? $user->riderProfile !== null
            : $user->riderProfile()->exists();

        return $this->forRole($hasRiderProfile ? UserRole::RIDER : UserRole::CUSTOMER);
    }

    /**
     * @param  array{admin_minutes: int|string, customer_minutes: int|string, rider_minutes: int|string}  $values
     * @return array{admin_minutes: int, customer_minutes: int, rider_minutes: int}
     */
    public function update(array $values, User $actor): array
    {
        $before = $this->all();

        $next = [
            'admin_minutes' => $this->clamp($values['admin_minutes'] ?? $before['admin_minutes'], 5, 240, self::DEFAULT_ADMIN_MINUTES),
            'customer_minutes' => $this->clamp($values['customer_minutes'] ?? $before['customer_minutes'], 5, 480, self::DEFAULT_CUSTOMER_MINUTES),
            'rider_minutes' => $this->clamp($values['rider_minutes'] ?? $before['rider_minutes'], 10, 720, self::DEFAULT_RIDER_MINUTES),
        ];

        Setting::set(self::KEY_ADMIN, $next['admin_minutes']);
        Setting::set(self::KEY_CUSTOMER, $next['customer_minutes']);
        Setting::set(self::KEY_RIDER, $next['rider_minutes']);
        Cache::forget(self::CACHE_KEY);

        $this->auditLogger->record(
            $actor,
            'security.session_timeouts.updated',
            $actor,
            $before,
            $next,
        );

        return $next;
    }

    private function clamp(mixed $value, int $min, int $max, int $fallback): int
    {
        if (! is_numeric($value)) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }
}
