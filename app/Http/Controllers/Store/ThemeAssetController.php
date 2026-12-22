<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Support\Themes\ThemeManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves files from themes/{slug}/assets/ (themes live outside public/). */
class ThemeAssetController extends Controller
{
    private const MIME = [
        'css' => 'text/css', 'js' => 'text/javascript', 'json' => 'application/json', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];

    public function __invoke(Request $request, ThemeManager $themes, string $theme, string $path): BinaryFileResponse
    {
        $file = $themes->assetFile($theme, $path);
        abort_unless($file, 404);

        return response()->file($file, [
            'Content-Type' => self::MIME[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'Cache-Control' => $request->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            // An SVG opened directly must not run script on the store's origin.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:",
        ]);
    }
}
