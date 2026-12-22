<?php

namespace App\Support\Install;

/**
 * Settings the install wizard saves (APP_KEY, database, store URL), kept in
 * storage/install.json instead of .env.
 *
 * On many hosts .env belongs to the FTP/SSH user and the web server can't
 * write it, while storage/ must be writable for Laravel to run at all. So the
 * wizard never needs .env: values saved here win, .env supplies the rest. Loaded before Laravel boots (see
 * Installer::bootEnvironment), so: no framework helpers here.
 */
class SiteConfig
{
    public function __construct(private string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /** @return array<string, string> */
    public function all(): array
    {
        if (! is_file($this->path)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($this->path), true);

        return is_array($data) ? array_map('strval', array_filter($data, 'is_scalar')) : [];
    }

    /** Merge values in. False when the file can't be written. */
    public function set(array $values): bool
    {
        $data = array_merge($this->all(), array_map(fn ($value) => (string) $value, $values));
        if ($data === $this->all() && is_file($this->path)) {
            return true;
        }

        $tmp = $this->path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n", LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0640);

        if (! @rename($tmp, $this->path)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }
}
