<?php

namespace App\Console\Commands;

use App\Support\Updates\Updater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Builds the two release zips from one staged copy (tracked source files +
 * production-only vendor/, no tests or dev tooling):
 *
 *  - isiplay-{v}.zip         installer: everything, plus a fresh .env
 *                            (no secrets; the wizard saves its own settings
 *                            in storage/install.json).
 *  - isiplay-{v}-update.zip  update: app code only. Nothing a store owns is
 *                            in it (Updater::PROTECTED: .env, storage/,
 *                            public/uploads/, themes/, addons/, …), so even
 *                            unpacking it over a store by hand can't
 *                            overwrite store files.
 *
 * isiplay-release.json at the top of each says what it is: type (install |
 * update), version, minimum PHP, oldest version it updates from, files to
 * delete.
 */
class BuildPackage extends Command
{
    protected $signature = 'isiplay:build {--ver= : version to stamp (default: config isiplay.version)} {--out=build : output directory}'
        .' {--since= : git tag/commit of the previous release; files deleted since then go in the "removed" list}'
        .' {--min-from= : oldest installed version this release may update from (stepped updates)}';

    protected $description = 'Build the installable Isiplay package (zip)';

    /** Tracked paths that don't belong in a release. */
    private const EXCLUDE = [
        'tests/', 'phpunit.xml', 'CLAUDE.md', '.editorconfig', '.gitattributes', '.gitignore', '.github/',
        'package.json', 'vite.config.js', 'resources/js/', 'resources/css/',
    ];

    public function handle(): int
    {
        $version = (string) ($this->option('ver') ?: config('isiplay.version'));
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $this->error("Version must look like 2.0.0, got [{$version}].");

            return self::FAILURE;
        }

        if ($version !== (string) config('isiplay.version')) {
            $this->warn("config/isiplay.php says ".config('isiplay.version').": stores updated with this zip will still show that version. Bump it there for a real release.");
        }

        $root = base_path();
        $out = $this->option('out');
        $out = str_starts_with($out, '/') ? $out : $root.'/'.$out;
        $stage = $out.'/stage';
        $zipPath = "{$out}/isiplay-{$version}.zip";
        $updatePath = "{$out}/isiplay-{$version}-update.zip";

        // A new file that was never `git add`ed is silently left out of the
        // zip, and stores crash on the missing class. Refuse instead.
        $untracked = array_filter(explode("\0", Process::path($root)->run(['git', 'ls-files', '--others', '--exclude-standard', '-z', '--', 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'lang'])->output()));
        if ($untracked !== []) {
            $this->error('Untracked files would be missing from the package — git add them first: '.implode(', ', array_slice($untracked, 0, 10)));

            return self::FAILURE;
        }

        if (trim(Process::path($root)->run('git status --porcelain')->output()) !== '') {
            $this->warn('Working tree has uncommitted changes — they are NOT in the package unless tracked files changed on disk.');
        }

        File::deleteDirectory($stage);
        File::ensureDirectoryExists($stage);

        $files = $this->trackedFiles($root);
        if ($files === []) {
            $this->error('No tracked files found (is this a git checkout?).');

            return self::FAILURE;
        }

        foreach ($files as $file) {
            File::ensureDirectoryExists(dirname("{$stage}/{$file}"));
            copy("{$root}/{$file}", "{$stage}/{$file}");
        }
        $this->info(count($files).' source files staged.');

        $this->info('Installing production dependencies…');
        $composer = Process::path($stage)->timeout(900)->run('composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts');
        if ($composer->failed()) {
            $this->error($composer->errorOutput() ?: $composer->output());

            return self::FAILURE;
        }

        // Runtime folders ship empty but present, so nothing has to be created by hand after upload.
        foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'public/uploads'] as $dir) {
            File::ensureDirectoryExists("{$stage}/{$dir}");
            if (! is_file("{$stage}/{$dir}/.gitkeep") && count(scandir("{$stage}/{$dir}")) === 2) {
                touch("{$stage}/{$dir}/.gitkeep");
            }
        }

        $commit = trim(Process::path($root)->run('git rev-parse --short HEAD')->output());
        file_put_contents("{$stage}/storage/version.json", json_encode([
            'version' => $version,
            'build_date' => now()->toIso8601String(),
            'commit' => $commit,
        ], JSON_PRETTY_PRINT));

        $minFrom = $this->option('min-from');
        if ($minFrom !== null && ! preg_match('/^\d+\.\d+\.\d+$/', $minFrom)) {
            $this->error("--min-from must look like 2.0.0, got [{$minFrom}].");

            return self::FAILURE;
        }
        $removed = $this->option('since') ? $this->removedSince($root, $this->option('since')) : [];
        if ($removed === null) {
            return self::FAILURE;
        }
        $manifest = fn (string $type) => json_encode([
            'type' => $type,
            'version' => $version,
            'min_php' => $this->minPhp($root),
            'min_from' => $minFrom,
            'removed' => $type === 'update' ? $removed : [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($removed !== []) {
            $this->info(count($removed).' file(s) listed as removed since '.$this->option('since').'.');
        }

        // Installer: a .env to look at and edit (the store doesn't need it).
        copy("{$stage}/.env.example", "{$stage}/.env");

        @unlink($zipPath);
        @unlink($updatePath);
        $count = $this->zip($stage, $zipPath, $manifest('install'), fn () => true);
        $updateCount = $this->zip($stage, $updatePath, $manifest('update'), fn (string $file) => self::inUpdate($file));
        File::deleteDirectory($stage);

        foreach ([[$zipPath, $count, 'installer'], [$updatePath, $updateCount, 'update']] as [$path, $files, $label]) {
            $this->info(sprintf('%s (%s) — %d files, %.1f MB, sha256 %s', $path, $label, $files, filesize($path) / 1048576, hash_file('sha256', $path)));
        }

        return self::SUCCESS;
    }

    /**
     * Files a store owns, never in the update zip: the updater's protected
     * list (.env, .htaccess, storage/, uploads, themes, add-ons) plus
     * .env.example. storage/version.json is the one exception, the
     * release's own version stamp.
     */
    public static function storeOwned(string $file): bool
    {
        if ($file === 'storage/version.json') {
            return false;
        }

        return $file === '.env.example' || app(Updater::class)->isProtected($file);
    }

    /** Documentation: in the installer, not needed by a running store. */
    public const INSTALL_ONLY = ['README.md', 'LICENSE', 'CONTRIBUTING.md', 'SECURITY.md', 'docs/'];

    /** What the update zip carries: the app's code, nothing the store or its host owns. */
    public static function inUpdate(string $file): bool
    {
        foreach (self::INSTALL_ONLY as $doc) {
            if ($file === $doc || (str_ends_with($doc, '/') && str_starts_with($file, $doc))) {
                return false;
            }
        }

        return ! self::storeOwned($file);
    }

    /** "^8.2" in composer.json → "8.2". */
    private function minPhp(string $root): ?string
    {
        $php = json_decode((string) file_get_contents("{$root}/composer.json"), true)['require']['php'] ?? '';

        return preg_match('/(\d+\.\d+(?:\.\d+)?)/', $php, $m) ? $m[1] : null;
    }

    /**
     * Release files deleted since $ref: the updater removes them from stores
     * (vendor/ is synced separately). null = git failed.
     *
     * @return list<string>|null
     */
    private function removedSince(string $root, string $ref): ?array
    {
        $diff = Process::path($root)->run(['git', 'diff', '--name-only', '--diff-filter=D', '-z', $ref, 'HEAD']);
        if ($diff->failed()) {
            $this->error("git diff against [{$ref}] failed: ".trim($diff->errorOutput()));

            return null;
        }

        return array_values(array_filter(explode("\0", $diff->output()), fn ($file) => $file !== '' && ! $this->excluded($file)));
    }

    private function excluded(string $file): bool
    {
        foreach (self::EXCLUDE as $prefix) {
            if ($file === $prefix || (str_ends_with($prefix, '/') && str_starts_with($file, $prefix))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function trackedFiles(string $root): array
    {
        $list = fn (string $dir) => array_values(array_filter(explode("\0", Process::path($dir)->run('git ls-files -z')->output())));

        $files = $list($root);

        return array_values(array_filter($files, fn (string $file) => ! $this->excluded($file) && is_file("{$root}/{$file}")));
    }

    /** @param  callable(string): bool  $keep */
    private function zip(string $dir, string $zipPath, string $manifest, callable $keep): int
    {
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('isiplay-release.json', $manifest);
        $count = 1;

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if ($file->isFile() && $keep($relative)) {
                $zip->addFile($file->getPathname(), $relative);
                $count++;
            }
        }
        $zip->close();

        return $count;
    }
}
