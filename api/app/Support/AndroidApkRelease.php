<?php

namespace App\Support;

class AndroidApkRelease
{
    /**
     * Locate the highest-versioned APK inside public/downloads, or fallback to pikit.apk.
     *
     * @return array{path: string, filename: string, url_path: string, size_bytes: int, size_label: string}|null
     */
    public static function resolve(): ?array
    {
        $downloadsDir = public_path('downloads');
        $versioned = glob($downloadsDir.DIRECTORY_SEPARATOR.'pikit-v*.apk') ?: [];

        $selectedPath = null;
        $highestVersion = null;

        foreach ($versioned as $candidate) {
            if (! is_file($candidate)) {
                continue;
            }
            $name = basename($candidate);
            if (preg_match('/^pikit-v([0-9]+(?:\.[0-9]+)*)\.apk$/i', $name, $match)) {
                $ver = $match[1];
                if ($highestVersion === null || version_compare($ver, $highestVersion, '>')) {
                    $highestVersion = $ver;
                    $selectedPath = $candidate;
                }
            } elseif ($selectedPath === null) {
                $selectedPath = $candidate;
            }
        }

        if ($selectedPath === null) {
            $fallback = $downloadsDir.DIRECTORY_SEPARATOR.'pikit.apk';
            if (is_file($fallback)) {
                $selectedPath = $fallback;
            }
        }

        if ($selectedPath === null || ! is_file($selectedPath)) {
            return null;
        }

        $filename = basename($selectedPath);
        $sizeBytes = (int) (@filesize($selectedPath) ?: 0);

        return [
            'path' => $selectedPath,
            'filename' => $filename,
            'url_path' => '/downloads/'.$filename,
            'size_bytes' => $sizeBytes,
            'size_label' => number_format($sizeBytes / 1048576, 1).' MB',
        ];
    }
}
