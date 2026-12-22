<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Support\Install\EnvFile;
use App\Support\Install\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstallWizardTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/isiplay-test-'.uniqid();
        File::makeDirectory($this->dir);
        file_put_contents($this->dir.'/.env', "APP_NAME=Laravel\nAPP_KEY=\nDB_PASSWORD=\n");

        config(['isiplay.state_dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_env_file_round_trips_awkward_values(): void
    {
        $env = new EnvFile($this->dir.'/.env');
        $env->set(['DB_PASSWORD' => 'p@ss "w$rd" \\1 #x', 'APP_NAME' => 'Toko Gamer', 'NEW_KEY' => 'abc']);

        $this->assertSame('p@ss "w$rd" \\1 #x', $env->get('DB_PASSWORD'));
        $this->assertSame('Toko Gamer', $env->get('APP_NAME'));
        $this->assertSame('abc', $env->get('NEW_KEY'));
        $this->assertSame(1, substr_count(file_get_contents($this->dir.'/.env'), 'DB_PASSWORD='));
    }

    public function test_first_boot_never_needs_a_writable_env(): void
    {
        // Typical shared host: .env (and the folder) owned by the FTP user,
        // only storage/ writable by the web server.
        File::makeDirectory($this->dir.'/storage');
        file_put_contents($this->dir.'/.env', "APP_KEY=\nDB_HOST=from-env\nDB_DATABASE=\n");
        file_put_contents($this->dir.'/storage/install.json', json_encode(['DB_HOST' => 'saved-host', 'DB_DATABASE' => 'saved_db']));
        chmod($this->dir.'/.env', 0444);
        $vars = ['APP_KEY', 'DB_HOST', 'DB_DATABASE', 'SESSION_DRIVER', 'APP_DEBUG'];
        $before = array_map(fn ($name) => getenv($name), array_combine($vars, $vars));

        $server = array_intersect_key($_SERVER, array_flip($vars));
        $globals = array_intersect_key($_ENV, array_flip($vars));
        putenv('SESSION_DRIVER');   // as on a host: not set anywhere

        try {
            Installer::bootEnvironment($this->dir);

            $saved = json_decode(file_get_contents($this->dir.'/storage/install.json'), true);
            $this->assertStringStartsWith('base64:', $saved['APP_KEY']);    // key kept in storage/
            $this->assertSame($saved['APP_KEY'], getenv('APP_KEY'));
            $this->assertSame('saved_db', getenv('DB_DATABASE'));
            $this->assertSame('saved-host', getenv('DB_HOST'));             // wins over .env's default
            $this->assertStringNotContainsString('base64:', file_get_contents($this->dir.'/.env'));
            $this->assertSame('file', getenv('SESSION_DRIVER'));            // Isiplay default, not Laravel's
        } finally {
            chmod($this->dir.'/.env', 0644);
            foreach ($before as $name => $value) {
                $value === false ? putenv($name) : putenv("{$name}={$value}");
                unset($_ENV[$name], $_SERVER[$name]);
            }
            $_SERVER += $server;
            $_ENV += $globals;
        }
    }

    public function test_env_file_is_not_rewritten_when_nothing_changes(): void
    {
        // `php artisan serve` restarts on any .env write; a retried step must not cause one.
        $env = new EnvFile($this->dir.'/.env');
        $env->set(['APP_NAME' => 'Toko']);
        touch($this->dir.'/.env', time() - 100);
        clearstatcache();
        $before = filemtime($this->dir.'/.env');

        $env->set(['APP_NAME' => 'Toko']);
        clearstatcache();
        $this->assertSame($before, filemtime($this->dir.'/.env'));

        $env->set(['APP_NAME' => 'Toko Baru']);
        clearstatcache();
        $this->assertGreaterThan($before, filemtime($this->dir.'/.env'));
    }

    public function test_database_step_is_mysql_only(): void
    {
        config(['isiplay.installed' => null]);

        // No SQLite choice: the store's database must be MySQL / MariaDB.
        $this->post('/install/database', ['connection' => 'sqlite'])
            ->assertSessionHasErrors(['host', 'port', 'database', 'username']);
        $this->assertStringNotContainsString('sqlite', file_get_contents($this->dir.'/.env'));
        $this->assertStringNotContainsString('sqlite', view('install.database', ['step' => 'database', 'steps' => ['requirements', 'database', 'account', 'distributor', 'payment', 'finish']])->render());
    }

    public function test_distributor_choices_are_digiflazz_and_vcgamers(): void
    {
        $offered = array_keys(app(\App\Integrations\ProviderRegistry::class)->offered('distributor'));
        $this->assertSame(['digiflazz', 'vcg', 'manual'], $offered);

        // A store that already set up VIP Reseller keeps seeing it.
        Integration::create(['type' => 'distributor', 'provider' => 'vip', 'name' => 'VIP', 'is_active' => true, 'credentials' => []]);
        $this->assertContains('vip', array_keys(app(\App\Integrations\ProviderRegistry::class)->offered('distributor')));
    }

    public function test_wizard_from_start_to_finish(): void
    {
        config(['isiplay.installed' => null]);

        $this->get('/')->assertRedirect('/install');
        $this->get('/admin/login')->assertRedirect('/install'); // no admin yet
        // Tables already exist in the test database → wizard resumes at the account step.
        $this->get('/install')->assertRedirect('/install/account');
        $this->get('/install/distributor')->assertRedirect('/install/account');

        $this->post('/install/account', ['store_name' => 'Toko Gamer', 'name' => 'Owner', 'email' => 'owner@x.test', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'])
            ->assertRedirect('/install/distributor');

        $this->assertTrue(User::first()->isOwner());
        $this->assertAuthenticated('web');
        $this->assertSame('Toko Gamer', setting('store.name'));
        $this->assertSame('Toko Gamer', Installer::site()->all()['APP_NAME']);
        $this->assertTrue(Integration::where('provider', 'manual')->where('type', 'distributor')->value('is_active'));

        // A second owner can't be created through the wizard.
        $this->post('/install/account', ['store_name' => 'x', 'name' => 'x', 'email' => 'evil@x.test', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'])->assertRedirect('/admin/login');
        $this->assertSame(1, User::count());

        $this->get('/install/distributor')->assertOk()->assertSee('Digiflazz')->assertDontSee('Manual (diproses admin)');

        Http::fake(['api.digiflazz.com/*' => Http::response(['data' => ['deposit' => 1000]])]);
        $this->post('/install/provider/distributor', ['provider' => 'digiflazz', 'credentials' => ['digiflazz' => ['username' => 'u', 'api_key' => 'k']]])
            ->assertRedirect('/install/payment');
        $this->assertTrue(Integration::where('provider', 'digiflazz')->value('is_active'));

        $this->post('/install/provider/payment', ['skip' => 1])->assertRedirect('/install/finish');
        $this->get('/install/finish')->assertOk()->assertSee('schedule:run');

        $this->post('/install/finish')->assertRedirect('/admin/login');
        $this->assertFileExists($this->dir.'/installed.lock');

        $this->get('/install')->assertNotFound();
        $this->get('/')->assertOk();
    }

    public function test_provider_steps_need_the_owner_session(): void
    {
        config(['isiplay.installed' => null]);
        User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']);

        $this->get('/install/distributor')->assertRedirect('/admin/login');
        $this->post('/install/provider/distributor', ['skip' => 1])->assertForbidden();
        $this->post('/install/finish')->assertForbidden();
    }

    /** Reinstall onto a database that already has a store: sign in, no 429 loop. */
    public function test_existing_database_leads_to_sign_in_not_a_redirect_loop(): void
    {
        config(['isiplay.installed' => null]);
        User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']);

        $this->get('/install')->assertRedirect('/install/distributor');
        $this->get('/install/account')->assertRedirect('/admin/login');
        $this->get('/install/distributor')->assertRedirect('/admin/login');
        // Before the fix this bounced back to /install until throttled.
        $this->get('/admin/login')->assertOk()->assertSee('sudah punya akun admin');
        $this->get('/admin/orders')->assertRedirect('/install');

        $this->post('/admin/login', ['email' => 'o@x.test', 'password' => 'secret-pass'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/install');
        $this->get('/install')->assertRedirect('/install/distributor');
        $this->get('/install/distributor')->assertOk();
        // Typed in the address bar / refreshed: back to the step, never a 405.
        $this->get('/install/provider/distributor')->assertRedirect('/install');
        $this->get('/install/provider/payment')->assertRedirect('/install');
        $this->post('/install/provider/distributor', ['skip' => 1])->assertRedirect('/install/payment');
        $this->post('/install/provider/payment', ['skip' => 1])->assertRedirect('/install/finish');
        $this->post('/install/finish')->assertRedirect('/admin/login');
        $this->assertFileExists($this->dir.'/installed.lock');
    }

    /** Reinstall with a new APP_KEY onto a database whose credentials used the old one. */
    public function test_credentials_from_another_app_key_never_crash(): void
    {
        config(['isiplay.installed' => null]);
        $owner = User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']);
        $oldKey = 'base64:'.base64_encode(random_bytes(32));
        $old = new \Illuminate\Encryption\Encrypter(base64_decode(substr($oldKey, 7)), 'aes-256-cbc');
        foreach (['vcg' => 'VCGamers', 'digiflazz' => 'Digiflazz'] as $p => $name) {
            \Illuminate\Support\Facades\DB::table('integrations')->insert(['type' => 'distributor', 'provider' => $p, 'name' => $name, 'is_active' => true,
                'credentials' => $old->encryptString(json_encode(['username' => 'old-user', 'api_key' => 'old-key'])), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs($owner, 'web');

        $this->assertNull(Integration::where('provider', 'vcg')->first()->credentials);
        \App\Support\Redactor::forget();
        $this->assertSame('x', \App\Support\Redactor::text('x'));
        $this->get('/install/distributor')->assertOk()->assertSee('Kredensial lama perlu diisi ulang')->assertSee('VCGamers');
        config(['isiplay.installed' => true]);
        $this->get('/admin/integrations/distributor/vcg')->assertOk()->assertSee('Isi ulang semua kolom');
        config(['isiplay.installed' => null]);

        // Wrong key refused; the old key is taken and makes them readable.
        $this->post('/install/app-key', ['app_key' => 'base64:'.base64_encode(random_bytes(32))])->assertSessionHasErrors('app_key');
        $this->post('/install/app-key', ['app_key' => 'nonsense'])->assertSessionHasErrors('app_key');
        $this->post('/install/app-key', ['app_key' => $oldKey])->assertRedirect('/admin/login');
        $this->assertSame($oldKey, Installer::site()->all()['APP_KEY']);

        // Or simply save new credentials over the unreadable ones.
        Http::fake(['*' => Http::response(['data' => ['deposit' => 1000], 'balance' => 1000, 'status' => true, 'success' => true])]);
        $this->post('/install/provider/distributor', ['provider' => 'digiflazz', 'credentials' => ['digiflazz' => ['username' => 'u', 'api_key' => 'k']]])->assertRedirect('/install/payment');
        $this->assertSame('u', Integration::where('provider', 'digiflazz')->first()->credentials['username']);
    }

    public function test_unknown_old_key_forget_the_old_credentials(): void
    {
        config(['isiplay.installed' => null]);
        $owner = User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']);
        $old = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'aes-256-cbc');
        \Illuminate\Support\Facades\DB::table('integrations')->insert(['type' => 'payment', 'provider' => 'winpay', 'name' => 'Winpay', 'is_active' => true,
            'credentials' => $old->encryptString('{"a":"b"}'), 'created_at' => now(), 'updated_at' => now()]);
        $readable = Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'name' => 'Digiflazz', 'credentials' => ['username' => 'keep'], 'is_active' => true]);
        $this->actingAs($owner, 'web');

        $this->from('/install/payment')->post('/install/forget-credentials')->assertRedirect('/install/payment');
        $winpay = Integration::where('provider', 'winpay')->first();
        $this->assertNull($winpay->getRawOriginal('credentials'));
        $this->assertFalse($winpay->is_active);
        $this->assertSame('keep', $readable->fresh()->credentials['username']);
        $this->get('/install/payment')->assertOk()->assertSee('DOKU (Segera)')->assertDontSee('Kredensial lama perlu diisi ulang');
    }

    public function test_app_key_needs_the_signed_in_owner(): void
    {
        config(['isiplay.installed' => null]);
        $this->post('/install/app-key', ['app_key' => 'base64:'.base64_encode(random_bytes(32))])->assertForbidden();
        $this->post('/install/forget-credentials')->assertForbidden();
    }
}
