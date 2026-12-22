<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Updates\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class UpdaterTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/isiplay-update-'.bin2hex(random_bytes(4));
        $this->root = $this->dir.'/site';
        config([
            'isiplay.version' => '2.0.0',
            'isiplay.update_root' => $this->root,
            'isiplay.update_dir' => $this->dir.'/work',
        ]);

        // A tiny "installed" store.
        $this->writeFiles($this->root, [
            'artisan' => 'old',
            'config/isiplay.php' => "<?php return ['version' => '2.0.0'];",
            'app/Keep.php' => 'old keep',
            'app/Old.php' => 'old file',
            '.env' => 'APP_KEY=store-secret',
            'storage/logs/app.log' => 'log',
            'themes/mine/theme.json' => '{"name":"Mine"}',
            'vendor/gone/a.php' => 'old vendor',
            'vendor/kept/b.php' => 'old b',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @param array<string, string> $files */
    private function writeFiles(string $base, array $files): void
    {
        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname("{$base}/{$path}"));
            file_put_contents("{$base}/{$path}", $content);
        }
    }

    /** @param array<string, string> $files */
    private function zip(array $files, string $wrap = 'isiplay/'): string
    {
        $path = $this->dir.'/release-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($wrap.$name, $content);
        }
        $zip->close();

        return $path;
    }

    /** @return array<string, string> */
    private function release(string $version = '2.1.0', array $manifest = []): array
    {
        return [
            'artisan' => 'new',
            'config/isiplay.php' => "<?php return ['version' => '{$version}'];",
            'app/Keep.php' => 'new keep',
            'app/New.php' => 'brand new',
            'storage/version.json' => json_encode(['version' => $version]),
            'themes/mine/theme.json' => '{"name":"Overwritten"}',
            'vendor/kept/b.php' => 'new b',
            'isiplay-release.json' => json_encode($manifest + ['version' => $version, 'min_php' => '8.2', 'removed' => ['app/Old.php', '.env', '../escape.php']]),
        ];
    }

    private function owner(string $role = 'owner'): User
    {
        $user = User::create(['name' => 'Owner', 'email' => $role.'@x.test', 'password' => 'secret-pass-123', 'role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    /** Sends a zip the way the page does: ~half per chunk, then prepare. */
    private function upload(string $zipPath, string $password = 'secret-pass-123')
    {
        $id = bin2hex(random_bytes(16));
        $bytes = file_get_contents($zipPath);
        foreach (str_split($bytes, (int) ceil(strlen($bytes) / 2)) as $i => $piece) {
            $chunk = UploadedFile::fake()->createWithContent('chunk', $piece);
            $this->post(route('admin.update.chunk'), ['upload_id' => $id, 'index' => $i, 'chunk' => $chunk])->assertOk();
        }

        return $this->post(route('admin.update.prepare'), ['upload_id' => $id, 'current_password' => $password]);
    }

    public function test_page_links_to_the_update_page_and_is_owner_only(): void
    {
        $this->owner('admin');
        $this->get(route('admin.update.index'))->assertForbidden();

        $this->owner();
        $this->get(route('admin.update.index'))->assertOk()
            ->assertSee('Isiplay 2.0.0')
            ->assertSee('https://isiplay.dev/update?from=2.0.0', false);
    }

    public function test_full_update_replaces_code_and_keeps_store_files(): void
    {
        $this->owner();
        $this->upload($this->zip($this->release()))->assertSessionHasNoErrors();

        $pending = app(Updater::class)->pending();
        $this->assertSame('2.1.0', $pending['version']);
        $this->assertSame(['app/Old.php'], $pending['removed'], 'protected and unsafe paths never get deleted');
        $this->get(route('admin.update.index'))->assertSee('Siap dipasang: Isiplay 2.1.0');

        $this->post(route('admin.update.apply'), ['current_password' => 'secret-pass-123'])->assertRedirect(route('admin.update.index'));

        $this->assertSame('new keep', file_get_contents($this->root.'/app/Keep.php'));
        $this->assertSame('brand new', file_get_contents($this->root.'/app/New.php'));
        $this->assertFileDoesNotExist($this->root.'/app/Old.php');
        $this->assertFileDoesNotExist($this->root.'/vendor/gone/a.php', 'packages the release dropped are removed');
        $this->assertSame('new b', file_get_contents($this->root.'/vendor/kept/b.php'));
        $this->assertSame('APP_KEY=store-secret', file_get_contents($this->root.'/.env'));
        $this->assertSame('{"name":"Mine"}', file_get_contents($this->root.'/themes/mine/theme.json'));
        $this->assertFileExists($this->root.'/storage/logs/app.log');
        $this->assertStringContainsString('2.1.0', file_get_contents($this->root.'/storage/version.json'));
        $this->assertFileDoesNotExist($this->root.'/isiplay-release.json');

        // The page finishes by itself in the next request.
        $this->get(route('admin.update.index'))->assertSee(route('admin.update.finish'), false);
        $this->post(route('admin.update.finish'))->assertSessionHasNoErrors();
        $this->assertSame('done', app(Updater::class)->backup()['state']);

        // Rollback puts the old files back and removes the added ones.
        $this->post(route('admin.update.rollback'), ['current_password' => 'secret-pass-123'])->assertSessionHasNoErrors();
        $this->assertSame('old keep', file_get_contents($this->root.'/app/Keep.php'));
        $this->assertSame('old file', file_get_contents($this->root.'/app/Old.php'));
        $this->assertSame('old vendor', file_get_contents($this->root.'/vendor/gone/a.php'));
        $this->assertFileDoesNotExist($this->root.'/app/New.php');
        $this->assertFileDoesNotExist($this->root.'/storage/version.json', 'the stamp the update wrote is gone again');
        $this->assertSame('APP_KEY=store-secret', file_get_contents($this->root.'/.env'));
    }

    public function test_zip_at_top_level_and_version_from_config_without_manifest(): void
    {
        $files = $this->release('2.0.5');
        unset($files['isiplay-release.json']);
        $info = app(Updater::class)->inspect($this->zip($files, ''));

        $this->assertSame('2.0.5', $info['version']);
        $this->assertSame('', $info['root']);
        $this->assertSame([], $info['removed']);
    }

    public function test_rejects_wrong_zips(): void
    {
        $updater = app(Updater::class);
        $cases = [
            'sama atau lebih lama' => $this->release('2.0.0'),
            'hanya bisa dipasang dari 2.0.5' => $this->release('2.1.0', ['min_from' => '2.0.5']),
            'butuh PHP 99.0' => $this->release('2.1.0', ['min_php' => '99.0']),
            'bukan paket rilis' => $this->release() + ['.env' => 'APP_KEY=x'],
            'Ini zip instalasi' => $this->release('2.1.0', ['type' => 'install']) + ['.env' => 'APP_KEY='],
            'file artisan tidak ditemukan' => ['config/isiplay.php' => "<?php return ['version' => '9.0.0'];"],
        ];

        foreach ($cases as $message => $files) {
            try {
                $updater->inspect($this->zip($files));
                $this->fail("Expected rejection: {$message}");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }

        $path = $this->dir.'/evil.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('artisan', 'x');
        $zip->addFromString('../evil.php', 'x');
        $zip->close();
        $this->expectExceptionMessage('tidak aman');
        $updater->inspect($path);
    }

    public function test_prepare_needs_the_password_and_chunks_in_order(): void
    {
        $this->owner();
        $this->upload($this->zip($this->release()), 'wrong')->assertSessionHasErrors('current_password');

        $id = bin2hex(random_bytes(16));
        $this->post(route('admin.update.chunk'), ['upload_id' => $id, 'index' => 3, 'chunk' => UploadedFile::fake()->createWithContent('chunk', 'x')])
            ->assertStatus(422)->assertJson(['message' => 'Potongan upload tidak berurutan. Ulangi upload.']);
    }

    public function test_failed_copy_restores_the_old_files(): void
    {
        $this->owner();
        $this->upload($this->zip($this->release()))->assertSessionHasNoErrors();

        // app/New.php can't be written: a folder of that name is in the way.
        File::ensureDirectoryExists($this->root.'/app/New.php');

        $this->post(route('admin.update.apply'), ['current_password' => 'secret-pass-123'])->assertSessionHasErrors('update');
        $this->assertSame('old keep', file_get_contents($this->root.'/app/Keep.php'));
        $this->assertSame('old file', file_get_contents($this->root.'/app/Old.php'));
    }

    public function test_read_only_store_is_refused_before_anything_changes(): void
    {
        $this->owner();
        $this->upload($this->zip($this->release()))->assertSessionHasNoErrors();

        // As on a VPS where the files belong to the FTP user, not PHP.
        chmod($this->root.'/app/Keep.php', 0444);
        chmod($this->root.'/app', 0555);

        try {
            $this->post(route('admin.update.apply'), ['current_password' => 'secret-pass-123'])
                ->assertSessionHasErrors('update');
            $this->assertStringContainsString('tidak bisa ditulis', session('errors')->first('update'));
            $this->assertSame('old keep', file_get_contents($this->root.'/app/Keep.php'));
            $this->assertFileExists($this->root.'/app/Old.php');
            $this->assertNotNull(app(Updater::class)->pending());   // still waiting: fix permissions, click again
        } finally {
            chmod($this->root.'/app', 0755);
            chmod($this->root.'/app/Keep.php', 0644);
        }
    }

    public function test_update_zip_leaves_out_everything_a_store_owns(): void
    {
        $in = fn (string $file) => \App\Console\Commands\BuildPackage::inUpdate($file);

        // The store's and the host's files, and docs the store doesn't need.
        foreach (['.env', '.env.example', '.htaccess', 'public/.htaccess', 'storage/install.json', 'storage/app/.gitkeep', 'storage/logs/.gitkeep', 'bootstrap/cache/.gitkeep', 'public/uploads/.gitkeep', 'themes/.gitkeep', 'addons/.gitkeep',
            'README.md', 'LICENSE', 'CONTRIBUTING.md', 'SECURITY.md', 'docs/UPDATES.md', 'docs/examples/theme-starter/theme.json'] as $file) {
            $this->assertFalse($in($file), $file);
        }
        // The app's code, including config/ and bootstrap/ (code here, not settings).
        foreach (['storage/version.json', 'app/Models/Order.php', 'config/isiplay.php', 'bootstrap/app.php', 'public/index.php', 'artisan', 'composer.lock', 'vendor/autoload.php', 'resources/themes/editorial/theme.json', 'resources/views/store/game.blade.php'] as $file) {
            $this->assertTrue($in($file), $file);
        }
    }

    public function test_htaccess_is_never_touched_by_an_update(): void
    {
        $this->assertTrue(app(Updater::class)->isProtected('.htaccess'));
        $this->assertTrue(app(Updater::class)->isProtected('public/.htaccess'));
        $this->assertFalse(app(Updater::class)->isProtected('public/index.php'));
    }
}
