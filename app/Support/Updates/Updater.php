<?php

namespace App\Support\Updates;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Updates this install from a release zip the owner downloaded and uploads
 * by hand (admin → Sistem → Pembaruan). Nothing here talks to any server.
 *
 * Steps, each its own request so a slow host never runs one long call:
 *   1. receive()  — the zip arrives in ~1 MB chunks (upload limits on shared hosting).
 *   2. prepare()  — check the zip, read its version, keep it as the pending update.
 *   3. apply()    — maintenance on, back up the files it replaces, copy, delete
 *                   files the release dropped, clear caches. Rolls itself back on error.
 *   4. finish()   — a fresh request (new code loaded): migrate, maintenance off.
 *   rollback()    — put the backed-up files back (does not undo migrations).
 *
 * Never touched: .env, storage/, public/uploads/, themes/, addons/, bootstrap/cache/.
 */
class Updater
{
    /** Paths in the install that belong to the store, not to the release. */
    // .htaccess files belong to the hosting: cPanel writes its PHP-version
    // handler into the root one, owners add HTTPS redirects. An update never
    // replaces them; a needed change goes in the release notes instead.
    public const PROTECTED = ['.env', '.htaccess', 'public/.htaccess', 'storage/', 'public/uploads/', 'themes/', 'addons/', 'bootstrap/cache/', 'database/database.sqlite'];

    public const MANIFEST = 'isiplay-release.json';

    private const MAX_BYTES = 250 * 1024 * 1024;   // the zip itself

    private const MAX_UNPACKED = 600 * 1024 * 1024;

    private const MAX_ENTRIES = 40000;

    public function root(): string
    {
        return rtrim(config('isiplay.update_root') ?: base_path(), '/');
    }

    public function workDir(): string
    {
        $dir = rtrim(config('isiplay.update_dir') ?: storage_path('framework/updates'), '/');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    public function installedVersion(): string
    {
        return (string) config('isiplay.version');
    }

    /**
     * The Isiplay site, where release zips are published. Fixed in code on
     * purpose: if it ever moves, the next release changes it.
     */
    public const UPDATE_URL = 'https://isiplay.dev';

    /** Where "Cek pembaruan" sends the owner: a plain link, no request from here. */
    public function checkUrl(): string
    {
        return self::UPDATE_URL.'/update?from='.rawurlencode($this->installedVersion());
    }

    // ── 1. chunked upload ────────────────────────────────────────────────

    /** Append one chunk; chunks must come in order. Returns bytes received so far. */
    public function receive(string $uploadId, int $index, string $chunkPath): int
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
            throw new RuntimeException('ID upload tidak valid.');
        }
        $part = $this->workDir()."/upload-{$uploadId}.part";
        $seen = $this->workDir()."/upload-{$uploadId}.idx";

        if ($index === 0) {
            $this->clearUploads();
            @unlink($part);
            @unlink($seen);
        } elseif ((int) @file_get_contents($seen) !== $index - 1 || ! is_file($part)) {
            throw new RuntimeException('Potongan upload tidak berurutan. Ulangi upload.');
        }

        $size = (is_file($part) ? filesize($part) : 0) + filesize($chunkPath);
        if ($size > self::MAX_BYTES) {
            @unlink($part);
            throw new RuntimeException('Zip terlalu besar (maks. 250 MB).');
        }

        $in = fopen($chunkPath, 'rb');
        $out = fopen($part, 'ab');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        file_put_contents($seen, (string) $index);

        return $size;
    }

    // ── 2. check the zip ─────────────────────────────────────────────────

    /** @return array<string, mixed> the pending update */
    public function prepare(string $uploadId): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $uploadId) || ! is_file($part = $this->workDir()."/upload-{$uploadId}.part")) {
            throw new RuntimeException('File upload tidak ditemukan. Ulangi upload.');
        }

        $zipPath = $this->workDir().'/pending.zip';
        @unlink($this->workDir()."/upload-{$uploadId}.idx");
        rename($part, $zipPath);

        try {
            $info = $this->inspect($zipPath);
        } catch (RuntimeException $e) {
            @unlink($zipPath);
            throw $e;
        }

        $pending = $info + ['sha256' => hash_file('sha256', $zipPath), 'size' => filesize($zipPath), 'uploaded_at' => now()->toIso8601String()];
        $this->writeJson('pending.json', $pending);

        return $pending;
    }

    /**
     * Reads and checks a release zip without unpacking it.
     *
     * @return array{version: string, from: string, min_php: ?string, min_from: ?string, root: string, files: int, removed: list<string>}
     */
    public function inspect(string $zipPath): array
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
                $this->assertSafeName($name);
                if ($zip->getExternalAttributesIndex($i, $os, $attr) && $os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException("Zip berisi symlink: {$name}");
                }
                if (str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                    continue;
                }
                $bytes += (int) $stat['size'];
                $names[$i] = $name;
            }
            if ($bytes > self::MAX_UNPACKED) {
                throw new RuntimeException('Isi zip terlalu besar setelah diekstrak.');
            }

            $root = $this->rootPrefix($names);
            $type = json_decode((string) $zip->getFromName($root.self::MANIFEST), true)['type'] ?? null;
            if ($type === 'install') {
                throw new RuntimeException('Ini zip instalasi (untuk toko baru). Untuk memperbarui, upload file yang namanya berakhiran -update.zip dari halaman pembaruan.');
            }
            foreach ($names as $name) {
                $relative = substr($name, strlen($root));
                if ($relative === '.env' || $relative === 'storage/installed.lock') {
                    throw new RuntimeException("Zip berisi {$relative}. Ini bukan paket rilis Isiplay — pakai zip dari halaman pembaruan.");
                }
            }

            $manifest = [];
            if (($raw = $zip->getFromName($root.self::MANIFEST)) !== false) {
                $manifest = json_decode($raw, true);
                if (! is_array($manifest)) {
                    throw new RuntimeException(self::MANIFEST.' tidak valid (harus JSON).');
                }
            }
            $version = (string) ($manifest['version'] ?? $this->versionFromConfig((string) $zip->getFromName($root.'config/isiplay.php')));
        } finally {
            $zip->close();
        }

        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new RuntimeException('Versi rilis di dalam zip tidak terbaca.');
        }

        $from = $this->installedVersion();
        if (version_compare($version, $from, '<=')) {
            throw new RuntimeException("Zip ini versi {$version}, sama atau lebih lama dari versi terpasang ({$from}).");
        }
        $minFrom = $manifest['min_from'] ?? null;
        if ($minFrom && version_compare($from, (string) $minFrom, '<')) {
            throw new RuntimeException("Versi {$version} hanya bisa dipasang dari {$minFrom} ke atas. Pasang rilis di antaranya dulu (lihat halaman pembaruan).");
        }
        $minPhp = $manifest['min_php'] ?? null;
        if ($minPhp && version_compare(PHP_VERSION, (string) $minPhp, '<')) {
            throw new RuntimeException("Versi {$version} butuh PHP {$minPhp} atau lebih baru; server ini PHP ".PHP_VERSION.'.');
        }

        $removed = array_values(array_filter((array) ($manifest['removed'] ?? []), fn ($p) => is_string($p) && $this->safeRelative($p) && ! $this->isProtected($p)));

        return [
            'version' => $version,
            'from' => $from,
            'min_php' => $minPhp ? (string) $minPhp : null,
            'min_from' => $minFrom ? (string) $minFrom : null,
            'root' => $root,
            'files' => count(array_filter($names, fn ($n) => ! str_ends_with($n, '/'))),
            'removed' => $removed,
        ];
    }

    /** @return array<string, mixed>|null */
    public function pending(): ?array
    {
        $pending = $this->readJson('pending.json');

        return $pending && is_file($this->workDir().'/pending.zip') ? $pending : null;
    }

    public function cancel(): void
    {
        @unlink($this->workDir().'/pending.zip');
        @unlink($this->workDir().'/pending.json');
        $this->clearUploads();
    }

    // ── 3. copy the new files ────────────────────────────────────────────

    /** @return array<string, mixed> the backup record */
    public function apply(): array
    {
        $pending = $this->pending() ?? throw new RuntimeException('Tidak ada pembaruan yang menunggu. Upload zip-nya dulu.');
        if (version_compare($pending['from'], $this->installedVersion(), '!=')) {
            throw new RuntimeException('Versi terpasang berubah sejak zip diupload. Upload ulang zip-nya.');
        }

        $lock = fopen($this->workDir().'/update.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Pembaruan lain sedang berjalan.');
        }

        @set_time_limit(600);
        $root = $this->root();
        $stage = $this->workDir().'/stage';
        $backupDir = $this->workDir().'/backup';
        File::deleteDirectory($stage);

        try {
            $this->extract($this->workDir().'/pending.zip', $pending['root'], $stage);

            File::deleteDirectory($backupDir);
            File::ensureDirectoryExists($backupDir.'/files');
            $backup = ['from' => $pending['from'], 'to' => $pending['version'], 'at' => now()->toIso8601String(), 'added' => [], 'state' => 'copying'];

            // Everything the copy will overwrite or delete is saved first.
            $copy = [];
            foreach (File::allFiles($stage, true) as $file) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                if ($this->isProtected($relative) || $relative === self::MANIFEST) {
                    continue;
                }
                $copy[] = $relative;
            }
            $delete = $pending['removed'];
            if (is_dir($stage.'/vendor')) {
                $delete = array_merge($delete, $this->staleVendorFiles($root, $stage));
            }
            $delete = array_values(array_unique(array_filter($delete, fn ($p) => ! in_array($p, $copy, true) && is_file("{$root}/{$p}"))));
            $this->assertWritable($root, $copy);

            foreach (array_merge($copy, $delete) as $relative) {
                if (is_file("{$root}/{$relative}")) {
                    File::ensureDirectoryExists(dirname("{$backupDir}/files/{$relative}"));
                    copy("{$root}/{$relative}", "{$backupDir}/files/{$relative}");
                } else {
                    $backup['added'][] = $relative;
                }
            }
            $backup['deleted'] = $delete;
            // storage/ is the store's, except the version stamp the release replaces.
            $backup['had_version_file'] = is_file("{$root}/storage/version.json");
            if ($backup['had_version_file']) {
                copy("{$root}/storage/version.json", "{$backupDir}/version.json");
            }
            $this->writeJson('backup/backup.json', $backup);

            $this->maintenance(true);

            try {
                foreach ($copy as $relative) {
                    $target = "{$root}/{$relative}";
                    File::ensureDirectoryExists(dirname($target));
                    if (! @copy("{$stage}/{$relative}", $target)) {
                        throw new RuntimeException("Gagal menulis {$relative}. Pastikan folder toko bisa ditulis (izin 755/644).");
                    }
                }
                foreach ($delete as $relative) {
                    @unlink("{$root}/{$relative}");
                }
                if (is_file("{$stage}/storage/version.json")) {
                    File::ensureDirectoryExists("{$root}/storage");
                    copy("{$stage}/storage/version.json", "{$root}/storage/version.json");
                }
                $this->clearCaches();
            } catch (Throwable $e) {
                $this->restore($backup);
                $this->maintenance(false);
                throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
            }

            $backup['state'] = 'copied';
            $backup['copied'] = count($copy);
            $this->writeJson('backup/backup.json', $backup);
            $this->cancel();

            return $backup;
        } finally {
            File::deleteDirectory($stage);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // ── 4. migrate with the new code ─────────────────────────────────────

    /** @return string migrate output */
    public function finish(): string
    {
        $backup = $this->backup();
        if (! $backup || $backup['state'] !== 'copied') {
            throw new RuntimeException('Tidak ada pembaruan yang perlu diselesaikan.');
        }

        try {
            // Compiled config/routes/views/events from the old code go first,
            // so the migration (and the next visitor) runs on the new code.
            $this->clearCaches();
            foreach (['config:clear', 'route:clear', 'view:clear', 'event:clear'] as $command) {
                Artisan::call($command);
            }
            Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();
        } catch (Throwable $e) {
            report($e);
            $backup['state'] = 'failed';
            $backup['error'] = $e->getMessage();
            $this->writeJson('backup/backup.json', $backup);
            throw new RuntimeException('File sudah diganti, tapi migrasi database gagal: '.$e->getMessage().' Toko masih mode perawatan; kembalikan versi lama dengan tombol Rollback.', 0, $e);
        }

        $backup['state'] = 'done';
        $backup['finished_at'] = now()->toIso8601String();
        $this->writeJson('backup/backup.json', $backup);
        $this->maintenance(false);

        return $output;
    }

    /** @return array<string, mixed>|null the last update's backup record */
    public function backup(): ?array
    {
        return $this->readJson('backup/backup.json');
    }

    public function rollback(): array
    {
        $backup = $this->backup();
        if (! $backup || ! in_array($backup['state'], ['copied', 'failed', 'done'], true)) {
            throw new RuntimeException('Tidak ada cadangan untuk dikembalikan.');
        }

        $this->maintenance(true);
        try {
            $this->restore($backup);
            $this->clearCaches();
        } finally {
            $this->maintenance(false);
        }

        $backup['state'] = 'rolled_back';
        $this->writeJson('backup/backup.json', $backup);

        return $backup;
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /** @param array<string, mixed> $backup */
    private function restore(array $backup): void
    {
        $root = $this->root();
        $files = $this->workDir().'/backup/files';
        foreach (is_dir($files) ? File::allFiles($files, true) : [] as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            File::ensureDirectoryExists(dirname("{$root}/{$relative}"));
            copy($file->getPathname(), "{$root}/{$relative}");
        }
        foreach ($backup['added'] ?? [] as $relative) {
            @unlink("{$root}/{$relative}");
        }
        if (is_file($this->workDir().'/backup/version.json')) {
            copy($this->workDir().'/backup/version.json', "{$root}/storage/version.json");
        } elseif (array_key_exists('had_version_file', $backup) && ! $backup['had_version_file']) {
            @unlink("{$root}/storage/version.json");
        }
    }

    private function extract(string $zipPath, string $prefix, string $stage): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File bukan zip yang valid.');
        }
        try {
            File::ensureDirectoryExists($stage);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $this->assertSafeName($name);
                if (! str_starts_with($name, $prefix) || str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                    continue;
                }
                $target = $stage.'/'.substr($name, strlen($prefix));
                File::ensureDirectoryExists(dirname($target));
                $in = $zip->getStream($name) ?: throw new RuntimeException("Gagal membaca {$name} dari zip.");
                $out = fopen($target, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($out);
                fclose($in);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Stop before maintenance mode when PHP can't write the store's files
     * (on many VPS setups they belong to the FTP/SSH user, not the web
     * server), instead of failing halfway through the copy.
     *
     * @param  list<string>  $copy
     */
    private function assertWritable(string $root, array $copy): void
    {
        $blocked = [];
        foreach ($copy as $relative) {
            $target = "{$root}/{$relative}";
            $dir = dirname($target);
            while (! is_dir($dir) && $dir !== $root) {
                $dir = dirname($dir);
            }
            if ((is_file($target) && ! is_writable($target)) || ! is_writable($dir)) {
                $blocked[] = $relative;
                if (count($blocked) >= 3) {
                    break;
                }
            }
        }
        if ($blocked) {
            throw new RuntimeException('File toko tidak bisa ditulis oleh web server, mis. '.implode(', ', $blocked)
                .'. Belum ada yang diubah. Beri izin tulis ke folder toko untuk web server (mis. lewat SSH: chmod -R g+w <folder toko>, bila grup foldernya = grup web server), atau perbarui dengan menyalin isi zip lewat FTP/File Manager (kecuali .env dan storage/).');
        }
    }

    /** Files in vendor/ the new release no longer has (old packages). @return list<string> */
    private function staleVendorFiles(string $root, string $stage): array
    {
        if (! is_dir("{$root}/vendor") || is_link("{$root}/vendor")) {
            return [];
        }
        $stale = [];
        foreach (File::allFiles("{$root}/vendor", true) as $file) {
            $relative = 'vendor/'.str_replace('\\', '/', $file->getRelativePathname());
            if (! is_file("{$stage}/{$relative}")) {
                $stale[] = $relative;
            }
        }

        return $stale;
    }

    private function clearCaches(): void
    {
        // bootstrap/cache, or storage/framework/cache when bootstrap/cache
        // isn't writable (see Installer::bootEnvironment).
        $root = $this->root();
        foreach ([...(glob($root.'/bootstrap/cache/*.php') ?: []), ...array_map(fn ($f) => $root.'/storage/framework/cache/'.$f, ['services.php', 'packages.php', 'config.php', 'routes-v7.php', 'events.php'])] as $file) {
            @unlink($file);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function maintenance(bool $on): void
    {
        if (app()->runningUnitTests()) {
            return;
        }
        $mode = app()->maintenanceMode();
        // admin/update stays reachable (except list in bootstrap/app.php), so finish/rollback can run.
        $on ? $mode->activate(['retry' => 30, 'status' => 503]) : $mode->deactivate();
    }

    private function rootPrefix(array $names): string
    {
        if (in_array('artisan', $names, true)) {
            return '';
        }
        $candidates = array_values(array_filter($names, fn ($n) => preg_match('#^[^/]+/artisan$#', $n)));
        if (count($candidates) !== 1) {
            throw new RuntimeException('Ini bukan zip rilis Isiplay (file artisan tidak ditemukan).');
        }
        $prefix = substr($candidates[0], 0, -strlen('artisan'));
        foreach ($names as $name) {
            if (! str_starts_with($name, $prefix)) {
                throw new RuntimeException('Zip rilis harus berisi satu folder Isiplay saja.');
            }
        }

        return $prefix;
    }

    private function versionFromConfig(string $php): string
    {
        return preg_match("/'version'\s*=>\s*'([^']+)'/", $php, $m) ? $m[1] : '';
    }

    private function assertSafeName(string $name): void
    {
        if (! $this->safeRelative($name)) {
            throw new RuntimeException("Nama file tidak aman di dalam zip: {$name}");
        }
    }

    private function safeRelative(string $path): bool
    {
        return $path !== '' && ! str_contains($path, "\0") && ! str_contains($path, '\\') && ! str_starts_with($path, '/')
            && ! preg_match('#(^|/)\.\.(/|$)#', $path) && ! preg_match('/^[a-zA-Z]:/', $path);
    }

    public function isProtected(string $relative): bool
    {
        foreach (self::PROTECTED as $p) {
            if ($relative === rtrim($p, '/') || (str_ends_with($p, '/') && str_starts_with($relative, $p))) {
                return true;
            }
        }

        return false;
    }

    private function clearUploads(): void
    {
        foreach (glob($this->workDir().'/upload-*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** @return array<string, mixed>|null */
    private function readJson(string $name): ?array
    {
        $data = json_decode((string) @file_get_contents($this->workDir().'/'.$name), true);

        return is_array($data) ? $data : null;
    }

    private function writeJson(string $name, array $data): void
    {
        File::ensureDirectoryExists(dirname($this->workDir().'/'.$name));
        file_put_contents($this->workDir().'/'.$name, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
