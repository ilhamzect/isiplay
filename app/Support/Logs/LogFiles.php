<?php

namespace App\Support\Logs;

/**
 * The files in storage/logs: listing, emptying, and keeping them small so a
 * shared-hosting quota never fills up with old errors.
 */
class LogFiles
{
    /** A file above this is cut down to its newest KEEP_BYTES. */
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const KEEP_BYTES = 1024 * 1024;

    /** Daily files (laravel-2026-12-18.log) older than this are deleted. */
    public const KEEP_DAYS = 14;

    /** @return array<string, string> name => path, newest first */
    public static function all(): array
    {
        $paths = glob(storage_path('logs').'/*.log') ?: [];
        usort($paths, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $files = [];
        foreach ($paths as $path) {
            $files[basename($path)] = $path;
        }

        return $files;
    }

    public static function clear(string $path): void
    {
        file_put_contents($path, '', LOCK_EX);
    }

    /** @return array{trimmed: list<string>, deleted: list<string>} */
    public static function prune(): array
    {
        $trimmed = $deleted = [];
        $cutoff = now()->subDays(self::KEEP_DAYS)->getTimestamp();

        foreach (self::all() as $name => $path) {
            if (preg_match('/-\d{4}-\d{2}-\d{2}\.log$/', $name) && filemtime($path) < $cutoff) {
                @unlink($path) && $deleted[] = $name;

                continue;
            }
            if (filesize($path) > self::MAX_BYTES) {
                self::keepTail($path);
                $trimmed[] = $name;
            }
        }

        return ['trimmed' => $trimmed, 'deleted' => $deleted];
    }

    /** Keep the newest KEEP_BYTES, starting at a whole entry. */
    private static function keepTail(string $path): void
    {
        $handle = fopen($path, 'c+b');
        if (! $handle || ! flock($handle, LOCK_EX)) {
            return;
        }
        $size = filesize($path);
        fseek($handle, max(0, $size - self::KEEP_BYTES));
        $tail = (string) stream_get_contents($handle);
        if (preg_match('/^\[\d{4}-\d{2}-\d{2}/m', $tail, $m, PREG_OFFSET_CAPTURE)) {
            $tail = substr($tail, $m[0][1]);
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, '['.now()->format('Y-m-d H:i:s').'] '.app()->environment().".INFO: Log dipangkas otomatis: entri lama dihapus, ".round(self::KEEP_BYTES / 1048576)." MB terbaru disimpan.\n".$tail);
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
