<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    public function test_landing_page_promotes_the_android_app_download(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Download current version 1.0.10')
            ->assertSee('/downloads/pikit.apk', false)
            ->assertDontSee('Admin dashboard');
    }

    public function test_app_download_route_returns_the_android_apk(): void
    {
        $downloadPath = public_path('downloads/pikit.apk');
        $hadExistingApk = File::exists($downloadPath);
        $backupPath = $hadExistingApk ? $downloadPath.'.bak' : null;

        if ($hadExistingApk && $backupPath !== null) {
            File::copy($downloadPath, $backupPath);
        }

        File::ensureDirectoryExists(dirname($downloadPath));
        File::put($downloadPath, 'test-apk');

        try {
            $this->get('/downloads/pikit.apk')
                ->assertOk()
                ->assertDownload('pikit.apk');

            $this->get('/downloads/pikit-p2.apk')
                ->assertOk()
                ->assertDownload('pikit-p2.apk');
        } finally {
            if ($hadExistingApk && $backupPath !== null && File::exists($backupPath)) {
                File::move($backupPath, $downloadPath);
            } else {
                File::delete($downloadPath);
            }
        }
    }

    public function test_browser_app_route_remains_available(): void
    {
        $indexPath = public_path('index.html');
        $createdIndex = ! File::exists($indexPath);

        if ($createdIndex) {
            File::ensureDirectoryExists(dirname($indexPath));
            File::put($indexPath, '<!doctype html><div id="app"></div>');
        }

        try {
            $this->get('/login')->assertOk();
        } finally {
            if ($createdIndex) {
                File::delete($indexPath);
            }
        }
    }
}
