<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Addons\AddonManager;
use App\Support\Addons\Hooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class AddonsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Hooks::reset();
        $this->dir = sys_get_temp_dir().'/isiplay-addons-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir.'/addons');
        config(['isiplay.addons_path' => $this->dir.'/addons', 'isiplay.state_dir' => $this->dir]);
        app()->forgetInstance(AddonManager::class);
    }

    protected function tearDown(): void
    {
        Hooks::reset();
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function owner(string $role = 'owner'): User
    {
        $user = User::create(['name' => 'Owner', 'email' => $role.'@x.test', 'password' => 'secret-pass-123', 'role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function zipOf(string $src, string $wrap): UploadedFile
    {
        $path = $this->dir.'/upload-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach (File::allFiles($src) as $file) {
            $zip->addFile($file->getPathname(), $wrap.$file->getRelativePathname());
        }
        $zip->close();

        return new UploadedFile($path, basename($src).'.zip', 'application/zip', null, true);
    }

    /** A tiny add-on written on the fly: provider body and optional migration. */
    private function makeAddon(string $slug, string $class, string $boot, ?string $migration = null): void
    {
        $dir = $this->dir.'/addons/'.$slug;
        $ns = 'TestAddon\\'.$class;
        File::ensureDirectoryExists($dir.'/src');
        File::put($dir.'/addon.json', json_encode(['name' => $class, 'slug' => $slug, 'version' => '0.1.0', 'provider' => $ns.'\\Provider', 'autoload' => [$ns.'\\' => 'src/']]));
        File::put($dir.'/src/Provider.php', "<?php\nnamespace {$ns};\nclass Provider extends \\Illuminate\\Support\\ServiceProvider {\n    public function register(): void { {$boot} }\n    public function boot(): void { \$this->loadMigrationsFrom(__DIR__.'/../migrations'); }\n}\n");
        if ($migration) {
            File::ensureDirectoryExists($dir.'/migrations');
            File::put($dir.'/migrations/2030_01_01_000000_'.$slug.'.php', $migration);
        }
    }

    public function test_the_example_add_on_installs_enables_and_plugs_in(): void
    {
        $this->owner();

        $this->post('/admin/addons', ['package' => $this->zipOf(base_path('docs/examples/addon-announcement'), 'announcement/'), 'current_password' => 'secret-pass-123'])
            ->assertSessionHas('ok');
        $this->get('/admin/addons')->assertOk()->assertSee('Pengumuman')->assertSee('Mati');
        $this->get('/')->assertDontSee('isiplay-addon');

        $this->post('/admin/addons/announcement/enable')->assertSessionHas('ok');
        app('router')->getRoutes()->refreshNameLookups();
        $this->assertTrue(app(AddonManager::class)->enabled('announcement'));

        $this->get('/admin/home')->assertOk()->assertSee('Pengumuman');
        $this->get('/admin/announcement')->assertOk()->assertSee('Tambahkan section');
        $this->get('/admin')->assertSee(route('announcement.admin'), false);

        $this->put('/admin/home', ['sections' => ['sann00001' => ['type' => 'announcement', 'enabled' => '1', 'title' => 'Diskon hari ini', 'url' => '/artikel']]])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('Diskon hari ini')->assertSee('<meta name="isiplay-addon" content="announcement">', false);

        $this->post('/admin/addons/announcement/disable')->assertSessionHas('ok');
        $this->assertFalse(app(AddonManager::class)->enabled('announcement'));
    }

    public function test_enabling_runs_the_add_on_migrations(): void
    {
        $this->owner();
        $this->makeAddon('notes', 'Notes', '', "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class extends Migration { public function up(): void { Schema::create('addon_notes', function (Blueprint \$t) { \$t->id(); }); } };\n");

        $this->post('/admin/addons/notes/enable')->assertSessionHas('ok');
        $this->assertTrue(Schema::hasTable('addon_notes'));
    }

    public function test_a_broken_add_on_is_not_enabled_and_one_that_breaks_later_is_switched_off(): void
    {
        $this->owner();
        File::ensureDirectoryExists($this->dir.'/addons/ghost');
        File::put($this->dir.'/addons/ghost/addon.json', json_encode(['name' => 'Ghost', 'provider' => 'Nope\\Provider']));

        $this->post('/admin/addons/ghost/enable')->assertSessionHasErrors('addon');
        $this->assertFalse(app(AddonManager::class)->enabled('ghost'));

        // Enabled earlier, now throws while loading (e.g. after a bad update).
        $this->makeAddon('crashy', 'Crashy', "throw new \\RuntimeException('boom');");
        File::put($this->dir.'/addons.json', json_encode(['enabled' => ['crashy']]));
        app()->forgetInstance(AddonManager::class); // next request
        $manager = app(AddonManager::class);
        $manager->boot(app());

        $this->assertFalse($manager->enabled('crashy'));
        $this->assertStringContainsString('boom', $manager->error('crashy'));
        $this->get('/admin/addons')->assertSee('Dimatikan otomatis');
    }

    public function test_safe_mode_loads_no_add_ons(): void
    {
        $this->makeAddon('loud', 'Loud', "\\App\\Support\\Addons\\Hooks::slot('store.head', fn () => '<!-- loud -->');");
        File::put($this->dir.'/addons.json', json_encode(['enabled' => ['loud']]));

        config(['isiplay.safe_mode' => true]);
        app(AddonManager::class)->boot(app());
        $this->assertSame('', Hooks::render('store.head')->toHtml());

        config(['isiplay.safe_mode' => false]);
        app(AddonManager::class)->boot(app());
        $this->assertSame('<!-- loud -->', Hooks::render('store.head')->toHtml());
    }

    public function test_packages_may_not_carry_server_config_files(): void
    {
        $this->assertTrue(AddonManager::allowedFile('src/Provider.php'));
        $this->assertFalse(AddonManager::allowedFile('.htaccess'));
        $this->assertFalse(AddonManager::allowedFile('public/.user.ini'));
        $this->assertFalse(AddonManager::allowedFile('tool.phar'));
    }

    public function test_only_the_owner_manages_add_ons(): void
    {
        $this->owner('admin');
        $this->get('/admin/addons')->assertForbidden();

        config(['isiplay.package_upload' => false]);
        $this->actingAs(User::create(['name' => 'O', 'email' => 'o@x.test', 'password' => 'secret-pass-123', 'role' => 'owner']));
        $this->post('/admin/addons', ['package' => UploadedFile::fake()->create('a.zip', 1, 'application/zip'), 'current_password' => 'secret-pass-123'])->assertForbidden();
        $this->get('/admin/addons')->assertSee('Upload add-on dimatikan');
    }
}
