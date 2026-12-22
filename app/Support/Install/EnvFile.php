<?php

namespace App\Support\Install;

/**
 * Minimal .env reader/writer for the installer. Plain PHP on purpose: it also
 * runs from bootstrap/app.php before the framework exists.
 */
class EnvFile
{
    public function __construct(private string $path) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function get(string $key): ?string
    {
        if (! $this->exists()) {
            return null;
        }

        if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents($this->path), $m)) {
            $value = trim($m[1]);

            return preg_match('/^"(.*)"$/s', $value, $q) ? stripcslashes($q[1]) : $value;
        }

        return null;
    }

    /** @param array<string, string|int|bool|null> $values */
    public function set(array $values): bool
    {
        $content = $this->exists() ? (string) file_get_contents($this->path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->format($value);

            if (preg_match('/^'.preg_quote($key, '/').'=.*$/m', $content)) {
                // preg_replace_callback: the value may contain $ or \ that a replacement string would interpret.
                $content = preg_replace_callback('/^'.preg_quote($key, '/').'=.*$/m', fn () => $line, $content, 1);
            } else {
                $content = rtrim($content, "\n")."\n".$line."\n";
            }
        }

        // Unchanged: don't touch the file (a dev server that watches .env would restart for nothing).
        if ($this->exists() && $content === file_get_contents($this->path)) {
            return true;
        }

        return file_put_contents($this->path, $content, LOCK_EX) !== false;
    }

    private function format(string|int|bool|null $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $value = (string) $value;

        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@-]+$/', $value)) {
            return $value;
        }

        return '"'.addcslashes($value, '\\"$').'"';
    }
}
