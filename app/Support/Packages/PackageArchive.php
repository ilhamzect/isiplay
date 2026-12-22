<?php

namespace App\Support\Packages;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Unpacks an uploaded theme or add-on zip: the zip holds one
 * folder (or the files directly) with a manifest (theme.json / addon.json).
 *
 * Every entry is checked before anything is written: no paths that climb out
 * of the target, no symlinks, only allowed file types, size limits. The files
 * land in a temporary folder first and only replace the installed copy once
 * the whole archive was fine.
 */
class PackageArchive
{
    private const MAX_ENTRIES = 3000;

    private const MAX_BYTES = 80 * 1024 * 1024; // uncompressed

    /**
     * @param  callable(string $path): bool  $allowed  relative path (inside the package) → may it be installed?
     * @return array{dir: string, manifest: array<string, mixed>} files unpacked into a temp dir; caller moves it
     */
    public static function extract(string $zipPath, string $manifestName, callable $allowed): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File bukan zip yang valid.');
        }

        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('Zip kosong atau berisi terlalu banyak file.');
            }

            $names = [];
            $bytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) $stat['name'];

                if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')
                    || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('/^[a-zA-Z]:/', $name)) {
                    throw new RuntimeException("Nama file tidak aman di dalam zip: {$name}");
                }
                // Symlinks (unix mode in the external attributes) could point anywhere.
                if ($zip->getExternalAttributesIndex($i, $os, $attr) && $os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException("Zip berisi symlink: {$name}");
                }
                if (str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                    continue;
                }

                $bytes += (int) $stat['size'];
                $names[$i] = $name;
            }

            if ($bytes > self::MAX_BYTES) {
                throw new RuntimeException('Isi zip terlalu besar (maks. 80 MB setelah diekstrak).');
            }

            $root = self::rootPrefix($names, $manifestName);

            $tmp = storage_path('framework/packages/'.bin2hex(random_bytes(8)));
            File::ensureDirectoryExists($tmp);

            try {
                foreach ($names as $i => $name) {
                    $relative = substr($name, strlen($root));
                    if ($relative === '' || str_ends_with($relative, '/')) {
                        continue; // directory entry
                    }
                    if (! $allowed($relative)) {
                        throw new RuntimeException("Jenis file tidak diizinkan: {$relative}");
                    }

                    $target = $tmp.'/'.$relative;
                    File::ensureDirectoryExists(dirname($target));
                    $stream = $zip->getStream($zip->getNameIndex($i));
                    if (! $stream) {
                        throw new RuntimeException("Gagal membaca {$relative} dari zip.");
                    }
                    $out = fopen($target, 'wb');
                    stream_copy_to_stream($stream, $out, self::MAX_BYTES);
                    fclose($out);
                    fclose($stream);
                }

                $manifest = json_decode((string) @file_get_contents($tmp.'/'.$manifestName), true);
                if (! is_array($manifest)) {
                    throw new RuntimeException("{$manifestName} tidak valid (harus JSON).");
                }
            } catch (RuntimeException $e) {
                File::deleteDirectory($tmp);
                throw $e;
            }

            return ['dir' => $tmp, 'manifest' => $manifest];
        } finally {
            $zip->close();
        }
    }

    /** Move an extracted package into place, replacing an older copy only once the new one is there. */
    public static function install(string $tmp, string $target): void
    {
        File::ensureDirectoryExists(dirname($target));
        if (! is_writable(dirname($target))) {
            File::deleteDirectory($tmp);
            throw new RuntimeException('Folder '.basename(dirname($target)).'/ tidak bisa ditulis. Ubah izin foldernya (755) di hosting, lalu coba lagi.');
        }

        $old = null;
        if (is_dir($target)) {
            $old = $target.'.old-'.bin2hex(random_bytes(4));
            rename($target, $old);
        }

        if (! @rename($tmp, $target)) {
            File::copyDirectory($tmp, $target);
            File::deleteDirectory($tmp);
        }

        if ($old) {
            File::deleteDirectory($old);
        }
    }

    /**
     * The folder inside the zip that holds the manifest: "" when it sits at the
     * top, "name/" when the zip wraps everything in one folder.
     *
     * @param  array<int, string>  $names
     */
    private static function rootPrefix(array $names, string $manifestName): string
    {
        if (in_array($manifestName, $names, true)) {
            return '';
        }

        $candidates = array_values(array_filter($names, fn ($n) => preg_match('#^[^/]+/'.preg_quote($manifestName, '#').'$#', $n)));
        if (count($candidates) !== 1) {
            throw new RuntimeException("{$manifestName} tidak ditemukan di dalam zip.");
        }

        $prefix = substr($candidates[0], 0, -strlen($manifestName));
        foreach ($names as $name) {
            if (! str_starts_with($name, $prefix)) {
                throw new RuntimeException("Zip harus berisi satu folder dengan {$manifestName} di dalamnya.");
            }
        }

        return $prefix;
    }
}
