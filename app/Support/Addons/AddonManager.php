<?php

namespace App\Support\Addons;

use App\Support\Packages\PackageArchive;
use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Add-ons (plugins): a folder in addons/ with an addon.json
 * manifest naming a Laravel service provider and where its classes live.
 * The provider can do anything a Laravel package does (routes, views,
 * migrations, commands) and plug into the core through Hooks.
 *
 * Which add-ons are enabled is kept in a small file (storage/addons.json),
 * not the database, so they load before anything else and a broken one can
 * be switched off by hand. An add-on that throws while loading is disabled
 * automatically and the error shown in admin. ISIPLAY_SAFE_MODE=true in .env
 * skips all add-ons.
 */
class AddonManager
{
    private const SLUG = '/^[a-z0-9][a-z0-9-]{1,39}$/';

    /** @var array<string, Addon>|null */
    private ?array $addons = null;

    /** @var array<string, string> slug => provider class, loaded this request */
    private array $loaded = [];

    public function path(string $slug = ''): string
    {
        $base = rtrim((string) (config('isiplay.addons_path') ?: base_path('addons')), '/');

        return $slug === '' ? $base : $base.'/'.$slug;
    }

    public function statePath(): string
    {
        return rtrim((string) (config('isiplay.state_dir') ?: storage_path()), '/').'/addons.json';
    }

    /** @return array<string, Addon> */
    public function all(): array
    {
        if ($this->addons !== null) {
            return $this->addons;
        }

        $addons = [];
        foreach (glob($this->path().'/*/addon.json') ?: [] as $file) {
            $slug = basename(dirname($file));
            $manifest = json_decode((string) file_get_contents($file), true);
            if (preg_match(self::SLUG, $slug) && is_array($manifest)) {
                $addons[$slug] = Addon::fromManifest($slug, dirname($file), $manifest);
            }
        }
        uasort($addons, fn (Addon $a, Addon $b) => $a->name <=> $b->name);

        return $this->addons = $addons;
    }

    public function find(string $slug): ?Addon
    {
        return $this->all()[$slug] ?? null;
    }

    public function enabled(string $slug): bool
    {
        return in_array($slug, $this->state()['enabled'], true);
    }

    public function error(string $slug): ?string
    {
        return $this->state()['errors'][$slug] ?? null;
    }

    public function safeMode(): bool
    {
        return (bool) config('isiplay.safe_mode');
    }

    /** Register every enabled add-on. Called from AppServiceProvider::register(). */
    public function boot(Application $app): void
    {
        if ($this->safeMode()) {
            return;
        }

        foreach ($this->state()['enabled'] as $slug) {
            $addon = $this->find($slug);
            if (! $addon) {
                continue; // folder removed by hand
            }

            try {
                $this->load($app, $addon);
            } catch (Throwable $e) {
                $this->disable($slug, 'Dimatikan otomatis karena error saat dimuat: '.mb_substr($e->getMessage(), 0, 500));
                report($e);
            }
        }
    }

    public function enable(Application $app, string $slug): Addon
    {
        $addon = $this->find($slug) ?? throw new RuntimeException('Add-on tidak ditemukan.');
        if (! $addon->compatible()) {
            throw new RuntimeException("{$addon->name} butuh Isiplay {$addon->requires} atau lebih baru.");
        }

        if (! isset($this->loaded[$slug])) {
            $this->load($app, $addon); // throws on a broken add-on: nothing is saved
        }

        // Its migrations were registered by the provider just now.
        Artisan::call('migrate', ['--force' => true]);

        $state = $this->state();
        $state['enabled'] = array_values(array_unique([...$state['enabled'], $slug]));
        unset($state['errors'][$slug]);
        $this->write($state);

        return $addon;
    }

    public function disable(string $slug, ?string $error = null): void
    {
        $state = $this->state();
        $state['enabled'] = array_values(array_diff($state['enabled'], [$slug]));
        if ($error) {
            $state['errors'][$slug] = $error;
        } else {
            unset($state['errors'][$slug]);
        }
        $this->write($state);
    }

    public function installZip(string $zipPath): Addon
    {
        $package = PackageArchive::extract($zipPath, 'addon.json', fn (string $path) => self::allowedFile($path));
        $manifest = $package['manifest'];

        $slug = (string) ($manifest['slug'] ?? Str::slug((string) ($manifest['name'] ?? '')));
        if (! preg_match(self::SLUG, $slug) || empty($manifest['name']) || empty($manifest['provider'])) {
            File::deleteDirectory($package['dir']);
            throw new RuntimeException('addon.json harus berisi "name", "slug" (huruf kecil, angka, tanda minus) dan "provider".');
        }
        if ($this->enabled($slug)) {
            File::deleteDirectory($package['dir']);
            throw new RuntimeException('Add-on ini sedang aktif. Matikan dulu sebelum memasang versi baru.');
        }

        PackageArchive::install($package['dir'], $this->path($slug));
        $this->addons = null;

        return $this->find($slug) ?? throw new RuntimeException('Add-on gagal dipasang.');
    }

    public function delete(string $slug): void
    {
        $addon = $this->find($slug) ?? throw new RuntimeException('Add-on tidak ditemukan.');
        if ($this->enabled($slug)) {
            throw new RuntimeException('Matikan add-on dulu sebelum menghapusnya.');
        }

        File::deleteDirectory($addon->dir);
        $this->disable($slug); // clears a stored error
        $this->addons = null;
    }

    /** Package contents: code and assets, but nothing a web server might execute or obey on its own. */
    public static function allowedFile(string $path): bool
    {
        if (preg_match('#(^|/)\.#', $path)) {
            return false; // .htaccess, .env, .git…
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), [
            'php', 'json', 'md', 'txt', 'css', 'js', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico',
            'woff', 'woff2', 'ttf', 'otf', 'xml', 'yml', 'yaml', 'csv', 'stub', 'lock',
        ], true) || in_array(basename($path), ['LICENSE', 'README'], true);
    }

    private function load(Application $app, Addon $addon): void
    {
        if (! $addon->compatible()) {
            throw new RuntimeException("{$addon->name} butuh Isiplay {$addon->requires}.");
        }

        $loader = $this->classLoader();
        foreach ($addon->autoload as $namespace => $dir) {
            $loader->addPsr4($namespace, $addon->dir.'/'.$dir);
        }
        if (is_file($addon->dir.'/vendor/autoload.php')) {
            require_once $addon->dir.'/vendor/autoload.php';
        }

        if (! class_exists($addon->provider)) {
            throw new RuntimeException("Class {$addon->provider} tidak ditemukan. Cek \"provider\" dan \"autoload\" di addon.json.");
        }

        $app->register($addon->provider);
        $this->loaded[$addon->slug] = $addon->provider;
    }

    private function classLoader(): ClassLoader
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            return $loader;
        }

        throw new RuntimeException('Composer autoloader tidak tersedia.');
    }

    /** @return array{enabled: list<string>, errors: array<string, string>} */
    private function state(): array
    {
        $data = is_file($this->statePath()) ? json_decode((string) file_get_contents($this->statePath()), true) : null;

        return [
            'enabled' => array_values(array_filter((array) ($data['enabled'] ?? []), fn ($s) => is_string($s) && preg_match(self::SLUG, $s))),
            'errors' => array_filter((array) ($data['errors'] ?? []), 'is_string'),
        ];
    }

    private function write(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->statePath()));
        file_put_contents($this->statePath(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n", LOCK_EX);
    }
}
