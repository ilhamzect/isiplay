<?php

namespace App\Support\Themes;

use App\Support\Packages\PackageArchive;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Storefront themes: a theme is a folder in themes/ with a
 * theme.json manifest. It can
 *   - override any storefront view: themes/{slug}/views/home.blade.php
 *     replaces resources/views/store/home.blade.php (same relative path);
 *   - add stylesheets / scripts from its assets/ folder (manifest "styles",
 *     "scripts"), served by the theme-assets route;
 *   - bring default colours (manifest "colors"), applied when activated.
 * Anything a theme doesn't override falls back to the built-in Legacy theme.
 */
class ThemeManager
{
    /** The built-in fallback: the store views in resources/views/store. */
    public const DEFAULT = 'legacy';

    /** Theme a store uses until the owner picks one (ships in resources/themes). */
    public const DEFAULT_ACTIVE = 'editorial';

    private const SLUG = '/^[a-z0-9][a-z0-9-]{1,39}$/';

    public const ASSET_TYPES = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'json', 'mp4', 'webm'];

    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    private ?string $active = null;

    public function __construct(private Settings $settings) {}

    public function path(string $slug = ''): string
    {
        $base = rtrim((string) (config('isiplay.themes_path') ?: base_path('themes')), '/');

        return $slug === '' ? $base : $base.'/'.$slug;
    }

    /** Themes that ship with Isiplay: can't be deleted or replaced by an upload. */
    public function bundledPath(): string
    {
        return rtrim((string) (config('isiplay.bundled_themes_path') ?: resource_path('themes')), '/');
    }

    /** @return array<string, Theme> built-in first, then installed folders by name */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [self::DEFAULT => Theme::builtIn()];
        foreach ([$this->bundledPath() => true, $this->path() => false] as $base => $bundled) {
            foreach (glob($base.'/*/theme.json') ?: [] as $file) {
                $slug = basename(dirname($file));
                if (isset($themes[$slug]) || ! preg_match(self::SLUG, $slug)) {
                    continue;
                }
                $manifest = json_decode((string) file_get_contents($file), true);
                if (is_array($manifest)) {
                    $themes[$slug] = Theme::fromManifest($slug, dirname($file), $manifest, $bundled);
                }
            }
        }
        uasort($themes, fn (Theme $a, Theme $b) => [! $a->shipped(), $a->name] <=> [! $b->shipped(), $b->name]);

        return $this->themes = $themes;
    }

    public function find(string $slug): ?Theme
    {
        return $this->all()[$slug] ?? null;
    }

    public function active(): Theme
    {
        if ($this->active === null) {
            try {
                $slug = (string) $this->settings->get('theme.active', self::DEFAULT_ACTIVE);
            } catch (Throwable) {
                $slug = self::DEFAULT; // installer: no database yet
            }
            $theme = $this->find($slug);
            $this->active = $theme && $theme->compatible() ? $slug : self::DEFAULT;
            if ($theme === null && $slug !== self::DEFAULT_ACTIVE && isset($this->all()[self::DEFAULT_ACTIVE])) {
                $this->active = self::DEFAULT_ACTIVE; // a deleted theme falls back to the default, not to Legacy
            }
        }

        return $this->all()[$this->active];
    }

    public function activate(string $slug): Theme
    {
        $theme = $this->find($slug) ?? throw new RuntimeException('Tema tidak ditemukan.');
        if (! $theme->compatible()) {
            throw new RuntimeException("Tema {$theme->name} butuh Isiplay {$theme->requires} atau lebih baru.");
        }

        $this->settings->set('theme.active', $slug);
        if ($theme->colors) {
            $this->settings->set('theme.colors', $theme->colors);
        }
        $this->active = $slug;

        return $theme;
    }

    /** Absolute path of the active theme's copy of a storefront view, if it has one. */
    public function viewFor(string $name): ?string
    {
        if (! str_starts_with($name, 'store.')) {
            return null;
        }
        $theme = $this->active();
        if ($theme->builtIn) {
            return null;
        }
        $relative = str_replace('.', '/', substr($name, strlen('store.')));
        $file = $theme->dir.'/views/'.$relative.'.blade.php';

        return is_file($file) ? $file : null;
    }

    /** URL of a file in a theme's assets/ folder. */
    public function asset(string $path, ?Theme $theme = null): string
    {
        $theme ??= $this->active();

        // Served with a year-long immutable cache: the key must change whenever
        // the file does (an update keeps the theme's version, e.g. built-ins).
        $file = $theme->dir.'/assets/'.ltrim($path, '/');
        $version = $theme->version.(is_file($file) ? '.'.filemtime($file) : '');

        return route('theme.asset', ['theme' => $theme->slug, 'path' => ltrim($path, '/')]).'?v='.rawurlencode($version);
    }

    /** Absolute path for the theme-assets route, or null when it isn't a servable file of that theme. */
    public function assetFile(string $slug, string $path): ?string
    {
        $theme = $this->find($slug);
        if (! $theme || $theme->builtIn || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::ASSET_TYPES, true)) {
            return null;
        }
        $base = realpath($theme->dir.'/assets');
        $file = $base ? realpath($base.'/'.$path) : false;

        return $file && str_starts_with($file, $base.DIRECTORY_SEPARATOR) && is_file($file) ? $file : null;
    }

    /** Install (or update) a theme from an uploaded zip. */
    public function installZip(string $zipPath): Theme
    {
        $package = PackageArchive::extract($zipPath, 'theme.json', fn (string $path) => self::allowedFile($path));
        $manifest = $package['manifest'];

        $slug = (string) ($manifest['slug'] ?? Str::slug((string) ($manifest['name'] ?? '')));
        if (! preg_match(self::SLUG, $slug) || $slug === self::DEFAULT || empty($manifest['name'])
            || ($this->find($slug)?->bundled ?? false)) {
            File::deleteDirectory($package['dir']);
            throw new RuntimeException('theme.json harus berisi "name" dan "slug" (huruf kecil, angka, tanda minus; 2–40 karakter; bukan nama tema bawaan).');
        }

        PackageArchive::install($package['dir'], $this->path($slug));
        $this->themes = null;

        return $this->find($slug) ?? throw new RuntimeException('Tema gagal dipasang.');
    }

    public function delete(string $slug): void
    {
        $theme = $this->find($slug) ?? throw new RuntimeException('Tema tidak ditemukan.');
        if ($theme->shipped()) {
            throw new RuntimeException('Tema bawaan tidak bisa dihapus.');
        }
        if ($this->active()->slug === $slug) {
            throw new RuntimeException('Tema yang sedang aktif tidak bisa dihapus. Aktifkan tema lain dulu.');
        }

        File::deleteDirectory($theme->dir);
        $this->themes = null;
    }

    /** What may be inside a theme package: manifest, Blade views, static assets, docs. */
    public static function allowedFile(string $path): bool
    {
        if (in_array($path, ['theme.json', 'README.md', 'README.txt', 'LICENSE', 'LICENSE.md', 'LICENSE.txt', 'CHANGELOG.md'], true)) {
            return true;
        }
        if (preg_match('#^views/[a-zA-Z0-9_\-/]+\.blade\.php$#', $path)) {
            return true;
        }

        return str_starts_with($path, 'assets/') && ! preg_match('#(^|/)\.#', $path)
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::ASSET_TYPES, true);
    }
}
