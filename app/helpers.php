<?php

use App\Support\Settings;
use App\Support\Themes\ThemeManager;
use Illuminate\Support\HtmlString;

if (! function_exists('setting')) {
    /** Read a store setting from the `option` table (cached). */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('rupiah')) {
    function rupiah(float|int|string|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}

if (! function_exists('asset_version')) {
    /** asset() with the file's mtime appended, so browsers refetch it after an update. */
    function asset_version(string $path): string
    {
        $file = public_path($path);

        return is_file($file) ? asset($path).'?v='.filemtime($file) : asset($path);
    }
}

if (! function_exists('upload_url')) {
    /** URL of a file stored on the `uploads` disk (paths in the DB are always relative). */
    function upload_url(?string $path): ?string
    {
        return $path ? asset('uploads/'.ltrim($path, '/')) : null;
    }
}

if (! function_exists('lucide')) {
    /**
     * Inline a Lucide icon from resources/icons/lucide (ISC licence, files are
     * shipped with the app — no CDN). Unknown names render nothing.
     */
    function lucide(string $name, string $class = 'icon'): HtmlString
    {
        static $cache = [];

        if (! isset($cache[$name])) {
            $file = resource_path('icons/lucide/'.basename($name).'.svg');
            $svg = is_file($file) ? (string) file_get_contents($file) : '';
            $svg = preg_replace('/<!--.*?-->/s', '', $svg);
            // Size and class come from CSS, not from the file.
            $cache[$name] = trim(preg_replace('/\s+(class|width|height)="[^"]*"/', '', $svg, 3));
        }

        return new HtmlString(
            $cache[$name] === '' ? '' : preg_replace('/<svg/', '<svg class="'.e($class).'" aria-hidden="true"', $cache[$name], 1)
        );
    }
}

if (! function_exists('theme_asset')) {
    /** URL of a file in the active theme's assets/ folder, for theme views: theme_asset('img/logo.png'). */
    function theme_asset(string $path): string
    {
        return app(ThemeManager::class)->asset($path);
    }
}
