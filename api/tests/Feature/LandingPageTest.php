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
            ->assertSee('Download current version 1.0.15')
            ->assertSee('/downloads/pikit-v', false)
            ->assertDontSee('Admin dashboard');
    }

    public function test_app_download_route_returns_the_android_apk(): void
    {
        $downloadsDir = public_path('downloads');
        File::ensureDirectoryExists($downloadsDir);

        $backups = [];
        foreach (glob($downloadsDir.DIRECTORY_SEPARATOR.'pikit*.apk') ?: [] as $existing) {
            $backup = $existing.'.bak';
            File::move($existing, $backup);
            $backups[] = [$existing, $backup];
        }

        $versionedPath = $downloadsDir.DIRECTORY_SEPARATOR.'pikit-v1.0.15.apk';
        File::put($versionedPath, 'test-apk');

        try {
            $this->get('/downloads/pikit-v1.0.15.apk')
                ->assertOk()
                ->assertDownload('pikit-v1.0.15.apk');

            $this->get('/downloads/pikit.apk')
                ->assertOk()
                ->assertDownload('pikit-v1.0.15.apk');

            $this->get('/downloads/pikit-p2.apk')
                ->assertOk()
                ->assertDownload('pikit-v1.0.15.apk');
        } finally {
            File::delete($versionedPath);
            foreach ($backups as [$original, $backup]) {
                if (File::exists($backup)) {
                    File::move($backup, $original);
                }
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
