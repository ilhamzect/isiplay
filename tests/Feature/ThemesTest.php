<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class ThemesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/isiplay-themes-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir);
        config(['isiplay.themes_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function owner(string $role = 'owner'): User
    {
        $user = User::create(['name' => 'Owner', 'email' => $role.'@x.test', 'password' => 'secret-pass-123', 'role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function starterZip(array $extra = [], string $wrap = 'starter/'): UploadedFile
    {
        $path = $this->dir.'/../upload-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $src = base_path('docs/examples/theme-starter');
        foreach (File::allFiles($src) as $file) {
            $zip->addFile($file->getPathname(), $wrap.$file->getRelativePathname());
        }
        foreach ($extra as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return new UploadedFile($path, 'starter.zip', 'application/zip', null, true);
    }

    public function test_an_installed_theme_restyles_the_store_and_overrides_views(): void
    {
        File::copyDirectory(base_path('docs/examples/theme-starter'), $this->dir.'/starter');
        $this->owner();

        $this->get('/admin/themes')->assertOk()->assertSee('Legacy')->assertSee('Starter');
        $this->post('/admin/themes/starter/activate')->assertSessionHas('ok');

        $this->assertSame('#0f172a', setting('theme.colors')['background-primary']);
        $this->put('/admin/home', ['sections' => ['stext0001' => ['type' => 'text', 'enabled' => '1', 'title' => 'Halo tema', 'align' => 'center']]]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('starter-text', $html);        // views/home/text.blade.php from the theme
        $this->assertMatchesRegularExpression('#/theme-assets/starter/css/theme.css\?v=1\.0\.0\.\d+#', $html); // version + file mtime

        $this->get('/theme-assets/starter/css/theme.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    }

    public function test_theme_assets_never_serve_anything_outside_assets(): void
    {
        File::copyDirectory(base_path('docs/examples/theme-starter'), $this->dir.'/starter');
        File::put($this->dir.'/secret.css', 'x');

        $this->get('/theme-assets/starter/../theme.json')->assertNotFound();
        $this->get('/theme-assets/starter/..%2F..%2Fsecret.css')->assertNotFound();
        $this->get('/theme-assets/starter/../views/home/text.blade.php')->assertNotFound();
        $this->get('/theme-assets/legacy/css/base.css')->assertNotFound();
    }

    public function test_the_owner_installs_a_theme_zip_with_their_password(): void
    {
        $this->owner();

        $this->post('/admin/themes', ['package' => $this->starterZip(), 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDirectoryDoesNotExist($this->dir.'/starter');

        $this->post('/admin/themes', ['package' => $this->starterZip(), 'current_password' => 'secret-pass-123'])->assertSessionHas('ok');
        $this->assertFileExists($this->dir.'/starter/views/home/text.blade.php');
        $this->assertNotNull(app(ThemeManager::class)->find('starter'));
    }

    public function test_unsafe_theme_zips_are_rejected(): void
    {
        $this->owner();

        foreach ([
            ['starter/shell.php' => '<?php system($_GET[1]);'],
            ['starter/assets/.htaccess' => 'SetHandler application/x-httpd-php'],
            ['starter/../../evil.css' => 'x'],
        ] as $extra) {
            $this->post('/admin/themes', ['package' => $this->starterZip($extra), 'current_password' => 'secret-pass-123'])->assertSessionHasErrors('package');
        }
        $this->assertSame([], glob($this->dir.'/*'));
        $this->assertFileDoesNotExist(dirname($this->dir).'/evil.css');
    }

    public function test_the_active_theme_cannot_be_deleted_and_a_missing_one_falls_back(): void
    {
        File::copyDirectory(base_path('docs/examples/theme-starter'), $this->dir.'/starter');
        $this->owner();
        $this->post('/admin/themes/starter/activate');

        $this->delete('/admin/themes/starter')->assertSessionHasErrors('theme');
        $this->assertDirectoryExists($this->dir.'/starter');

        File::deleteDirectory($this->dir.'/starter'); // removed by hand on the server
        app()->forgetInstance(ThemeManager::class);
        $this->get('/')->assertOk()->assertDontSee('theme-assets/starter');
    }

    public function test_admins_switch_themes_but_only_the_owner_installs(): void
    {
        File::copyDirectory(base_path('docs/examples/theme-starter'), $this->dir.'/starter');
        $this->owner('admin');

        $this->post('/admin/themes/starter/activate')->assertSessionHas('ok');
        $this->post('/admin/themes', ['package' => $this->starterZip(), 'current_password' => 'secret-pass-123'])->assertForbidden();
        $this->delete('/admin/themes/legacy')->assertForbidden();
    }
}
