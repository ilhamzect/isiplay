<?php

namespace App\Support\Install;

/**
 * Install state + first-boot environment bootstrap.
 *
 * bootEnvironment() is called from bootstrap/app.php BEFORE Laravel boots, so
 * a freshly uploaded package (no .env, no key) can serve the install wizard.
 * Keep everything used by it free of framework helpers.
 */
class Installer
{
    public static function bootEnvironment(string $basePath): void
    {
        $env = new EnvFile($basePath.'/.env');
        $site = new SiteConfig($basePath.'/storage/install.json');

        // A .env to look at and edit is handy, but nothing depends on it.
        if (! $env->exists() && is_file($basePath.'/.env.example')) {
            @copy($basePath.'/.env.example', $basePath.'/.env');
        }

        $values = $site->all();

        if ((string) $env->get('APP_KEY') === '' && ($values['APP_KEY'] ?? '') === '') {
            // Unique per install: it encrypts provider credentials and sessions.
            $key = 'base64:'.base64_encode(random_bytes(32));
            if ($site->set(['APP_KEY' => $key])) {
                $values['APP_KEY'] = $key;
            } elseif (PHP_SAPI !== 'cli') {
                self::storageNotWritable($basePath);
            }
        }

        // What the wizard saved wins over .env (whose shipped defaults, like
        // DB_HOST=127.0.0.1, would otherwise hide it): Laravel's .env loader
        // never overwrites a variable that is already set.
        foreach ($values as $name => $value) {
            if ($value !== '') {
                self::putEnv($name, $value);
            }
        }

        // Then Isiplay's own defaults for anything neither file sets, so a
        // missing .env doesn't drop to Laravel's (SQLite, sessions in the
        // database), which would break the wizard before it can show.
        foreach (self::DEFAULTS as $name => $value) {
            if (getenv($name) === false && $env->get($name) === null) {
                self::putEnv($name, $value);
            }
        }

        // bootstrap/cache not writable (files owned by the FTP user):
        // keep Laravel's compiled caches in storage/ instead.
        if (is_dir($basePath.'/bootstrap/cache') && ! is_writable($basePath.'/bootstrap/cache') && is_writable($basePath.'/storage/framework/cache')) {
            foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php', 'APP_CONFIG_CACHE' => 'config.php', 'APP_ROUTES_CACHE' => 'routes-v7.php', 'APP_EVENTS_CACHE' => 'events.php'] as $name => $file) {
                if (getenv($name) === false) {
                    self::putEnv($name, $basePath.'/storage/framework/cache/'.$file);
                }
            }
        }
    }

    /** What .env.example sets; used when there's no .env at all. */
    private const DEFAULTS = [
        'APP_NAME' => 'Isiplay',
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => 'Asia/Jakarta',
        'APP_LOCALE' => 'id',
        'APP_FALLBACK_LOCALE' => 'en',
        'APP_MAINTENANCE_DRIVER' => 'file',
        'LOG_CHANNEL' => 'stack',
        'LOG_STACK' => 'single',
        'LOG_LEVEL' => 'error',
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'SESSION_DRIVER' => 'file',
        'SESSION_LIFETIME' => '120',
        'CACHE_STORE' => 'file',
        'QUEUE_CONNECTION' => 'database',
        'FILESYSTEM_DISK' => 'local',
        'MAIL_MAILER' => 'log',
    ];

    private static function putEnv(string $name, string $value): void
    {
        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    /** Laravel can't start without somewhere to keep its key: explain the fix. */
    private static function storageNotWritable(string $basePath): never
    {
        $dir = htmlspecialchars($basePath, ENT_QUOTES);
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo <<<HTML
            <!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Instalasi Isiplay</title>
            <body style="font-family:system-ui,sans-serif;max-width:620px;margin:60px auto;padding:0 20px;color:#141414;line-height:1.55">
            <h1 style="font-weight:400;font-size:28px">Folder <code>storage</code> belum bisa ditulis</h1>
            <p>Isiplay menyimpan pengaturannya di <code>{$dir}/storage</code>, tetapi web server belum boleh menulis ke folder itu.</p>
            <p><strong>Cara memperbaiki</strong>, lalu muat ulang halaman ini:</p>
            <ul>
            <li>File Manager hosting: klik kanan folder <code>storage</code> → Permissions → <code>775</code>, centang "recurse" / "terapkan ke isi folder".</li>
            <li>Atau lewat SSH, di folder Isiplay: <code>chmod -R 775 storage public/uploads</code></li>
            </ul>
            </body></html>
            HTML;
        exit;
    }

    public static function site(): SiteConfig
    {
        return new SiteConfig(self::stateDir().'/install.json');
    }

    public static function stateDir(): string
    {
        return rtrim(config('isiplay.state_dir') ?: storage_path(), '/');
    }

    public static function lockPath(): string
    {
        return self::stateDir().'/installed.lock';
    }

    /**
     * The database already holds an admin account (a reinstall onto an
     * existing database, or a wizard left after the account step).
     */
    public static function hasOwner(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasTable('users') && \App\Models\User::query()->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function installed(): bool
    {
        $forced = config('isiplay.installed');

        return $forced !== null ? (bool) $forced : is_file(self::lockPath());
    }

    public static function markInstalled(): void
    {
        file_put_contents(self::lockPath(), date('c'));
    }

    /**
     * @return list<array{label:string, ok:bool, detail:string}>
     */
    public static function requirements(): array
    {
        $checks = [[
            'label' => 'PHP 8.2 atau lebih baru',
            'ok' => PHP_VERSION_ID >= 80200,
            'detail' => PHP_VERSION,
        ]];

        foreach (['pdo_mysql', 'openssl', 'mbstring', 'curl', 'fileinfo', 'gd', 'bcmath', 'zip', 'ctype', 'json', 'tokenizer', 'xml'] as $ext) {
            // GD or Imagick: either is fine. The database must be MySQL / MariaDB.
            $ok = extension_loaded($ext) || ($ext === 'gd' && extension_loaded('imagick'));

            $checks[] = ['label' => 'Ekstensi PHP: '.$ext, 'ok' => $ok, 'detail' => $ok ? 'Tersedia' : 'Tidak ada'];
        }

        foreach (['storage', 'storage/framework', 'storage/logs', 'public/uploads'] as $path) {
            $full = base_path($path);
            if ($path === 'public/uploads' && ! is_dir($full)) {
                @mkdir($full, 0755, true);
            }
            $ok = is_writable($full);
            $checks[] = ['label' => 'Bisa ditulis: '.$path, 'ok' => $ok, 'detail' => $ok ? 'OK' : 'Belum bisa ditulis', 'path' => $path];
        }

        return $checks;
    }

    public static function requirementsMet(): bool
    {
        return ! in_array(false, array_column(self::requirements(), 'ok'), true);
    }
}
