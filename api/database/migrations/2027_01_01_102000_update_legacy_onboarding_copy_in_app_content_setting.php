<?php

use App\Models\Setting;
use App\Services\AppContentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $setting = Setting::query()->where('key', AppContentService::SETTING_KEY)->first();
        if (! $setting || ! is_string($setting->value) || $setting->value === '') {
            return;
        }

        $state = json_decode($setting->value, true);
        if (! is_array($state)) {
            return;
        }

        $legacyTitles = [
            'Waybill Pickup at the Depot' => 'Depot Waybill Pickup',
            'Transparent, Upfront Pricing' => 'Clear, Upfront Pricing',
        ];

        $legacyDescriptions = [
            'Goods arrived at Keffi motor park or a transport depot? A vetted rider collects them and brings them directly to you.' => 'Vetted riders collect and deliver to you.',
            'Pay one clear delivery fee based strictly on distance and speed. No price surprises or informal negotiations.' => 'Exact distance and speed fare upfront.',
            'Waybill photos at collection, live status milestones, and release confirmed with your unique delivery PIN.' => 'Photo proof and 4-digit PIN at handoff.',
        ];

        $changed = false;

        foreach (['draft', 'published'] as $branch) {
            $slides = $state[$branch]['onboarding']['slides'] ?? null;
            if (! is_array($slides)) {
                continue;
            }

            foreach ($slides as $index => $slide) {
                if (! is_array($slide)) {
                    continue;
                }

                $title = is_string($slide['title'] ?? null) ? trim($slide['title']) : null;
                if ($title !== null && isset($legacyTitles[$title])) {
                    $state[$branch]['onboarding']['slides'][$index]['title'] = $legacyTitles[$title];
                    $changed = true;
                }

                $description = is_string($slide['description'] ?? null) ? trim($slide['description']) : null;
                if ($description !== null && isset($legacyDescriptions[$description])) {
                    $state[$branch]['onboarding']['slides'][$index]['description'] = $legacyDescriptions[$description];
                    $changed = true;
                }
            }
        }

        if ($changed) {
            $setting->value = json_encode($state, JSON_THROW_ON_ERROR);
            $setting->save();
            Cache::forget(AppContentService::PUBLIC_CACHE_KEY);
        }
    }

    public function down(): void
    {
        // Non-destructive data update.
    }
};
