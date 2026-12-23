<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class LandingPageController extends Controller
{
    public function __invoke(): View
    {
        $apkPath = public_path('downloads/pikit.apk');
        $apkSizeLabel = is_file($apkPath)
            ? number_format(filesize($apkPath) / 1048576, 1) . ' MB'
            : null;

        return view('welcome', [
            'apkSizeLabel' => $apkSizeLabel,
        ]);
    }
}
