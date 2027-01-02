<?php

namespace App\Http\Controllers;

use App\Support\AndroidApkRelease;
use Illuminate\View\View;

class LandingPageController extends Controller
{
    public function __invoke(): View
    {
        $release = AndroidApkRelease::resolve();

        return view('welcome', [
            'apkSizeLabel' => $release['size_label'] ?? null,
            'apkFilename' => $release['filename'] ?? 'pikit-v1.0.18.apk',
            'apkDownloadUrl' => $release['url_path'] ?? '/downloads/pikit-v1.0.18.apk',
        ]);
    }
}
