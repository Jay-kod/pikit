<?php

namespace App\Http\Controllers;

use App\Support\AndroidApkRelease;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppDownloadController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $release = AndroidApkRelease::resolve();
        abort_if($release === null, 404);

        return response()->download(
            $release['path'],
            $release['filename'],
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
