<?php

namespace App\Http\Controllers\Install;

use App\Http\Controllers\Controller;
use App\Integrations\ProviderRegistry;
use App\Models\Integration;
use App\Models\User;
use App\Support\Install\Installer;
use App\Support\Settings;
use App\Support\WebCron;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * First-run wizard. Progress is derived from the real system state (reachable
 * database, owner account) rather than a session, so a wizard
 * abandoned halfway resumes at the right step.
 */
class InstallController extends Controller
{
    private const STEPS = ['requirements', 'database', 'account', 'distributor', 'payment', 'finish'];

    public function __construct(private ProviderRegistry $registry) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('install.step', $this->currentStep());
    }

    public function show(string $step): View|RedirectResponse
    {
        abort_unless(in_array($step, self::STEPS, true), 404);

        // Can't jump ahead of an unfinished prerequisite.
        $current = $this->currentStep();
        if (array_search($step, self::STEPS) > array_search($current, self::STEPS) && ! in_array($current, ['distributor', 'payment', 'finish'], true)) {
            return redirect()->route('install.step', $current);
        }

        // The database already has an admin (e.g. a reinstall onto existing
        // data): no second account; sign in with that one to continue.
        if ($step === 'account' && $current !== 'account') {
            return $this->signInToContinue();
        }

        // Owner exists but this visitor isn't signed in as them.
        if (in_array($step, ['distributor', 'payment', 'finish'], true) && ! Auth::guard('web')->check()) {
            return $this->signInToContinue();
        }

        $data = match ($step) {
            'requirements' => ['checks' => Installer::requirements(), 'met' => Installer::requirementsMet()],
            'distributor', 'payment' => [
                'type' => $step,
                'providers' => collect($this->registry->offered($step))
                    ->reject(fn ($class, $key) => in_array($key, ['manual', 'wallet'], true))
                    ->map(fn ($class) => ['label' => $class::label(), 'fields' => $class::credentialFields()]),
                'comingSoon' => $this->registry->comingSoon($step),
            ],
            'finish' => ['cron' => WebCron::cronCommand()],
            default => [],
        };
        if (in_array($step, ['distributor', 'payment', 'finish'], true)) {
            $data['unreadable'] = Integration::unreadable()->pluck('name')->all();
        }

        return view('install.'.$step, $data + ['step' => $step, 'steps' => self::STEPS]);
    }

    public function requirements(): RedirectResponse
    {
        return Installer::requirementsMet()
            ? redirect()->route('install.step', 'database')
            : back()->withErrors(['requirements' => 'Perbaiki dulu persyaratan yang belum terpenuhi.']);
    }

    public function database(Request $request): RedirectResponse
    {
        // MySQL / MariaDB only. SQLite still works for tests and local
        // development (DB_CONNECTION in .env), but not for a real store.
        $data = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:64'],
            'username' => ['required', 'string', 'max:64'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        $env = [
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => $data['host'], 'DB_PORT' => (int) $data['port'],
            'DB_DATABASE' => $data['database'], 'DB_USERNAME' => $data['username'], 'DB_PASSWORD' => (string) ($data['password'] ?? ''),
        ];
        config(['database.default' => 'mysql', 'database.connections.mysql' => array_merge(config('database.connections.mysql'), [
            'host' => $data['host'], 'port' => (int) $data['port'], 'database' => $data['database'],
            'username' => $data['username'], 'password' => (string) ($data['password'] ?? ''),
        ])]);

        try {
            DB::purge();
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return back()->withInput($request->except('password'))->withErrors(['database' => 'Tidak bisa terhubung ke database: '.$e->getMessage()]);
        }

        // Tables first, settings last: a half-finished step must not leave a
        // store that thinks its database is ready.
        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('db:seed', ['--force' => true]);
        } catch (Throwable $e) {
            return back()->withInput($request->except('password'))->withErrors(['database' => 'Gagal membuat tabel: '.$e->getMessage()]);
        }

        // storage/install.json, not .env: on many hosts the web server can't write .env.
        if (! Installer::site()->set($env)) {
            return back()->withInput($request->except('password'))->withErrors(['database' => 'Pengaturan tidak bisa disimpan: folder storage belum bisa ditulis.']);
        }

        return Installer::hasOwner() && ! Auth::guard('web')->check()
            ? $this->signInToContinue()
            : redirect()->route('install.step', 'account');
    }

    public function account(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        // The wizard only ever creates the first owner.
        if (User::exists()) {
            return $this->signInToContinue();
        }

        $owner = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => User::ROLE_OWNER]);

        // The remaining steps touch credentials, so they require this session.
        Auth::guard('web')->login($owner);
        $request->session()->regenerate();
        $settings->setMany(['store.name' => $data['store_name'], 'pricing.tiers' => config('isiplay.markup_tiers'), 'pricing.round_to' => 100]);

        // Sensible defaults so the store can sell something on day one.
        Integration::firstOrCreate(['type' => 'distributor', 'provider' => 'manual'], ['name' => 'Manual', 'is_active' => true]);
        Integration::firstOrCreate(['type' => 'payment', 'provider' => 'wallet'], ['name' => 'Saldo Akun', 'is_active' => true]);

        // Last, for the same reason as in database().
        Installer::site()->set(['APP_NAME' => $data['store_name'], 'APP_URL' => $request->getSchemeAndHttpHost()]);

        return redirect()->route('install.step', 'distributor');
    }

    public function provider(Request $request, string $type): RedirectResponse
    {
        abort_unless(in_array($type, ['distributor', 'payment'], true), 404);
        abort_unless(Auth::guard('web')->check(), 403);
        $next = $type === 'distributor' ? 'payment' : 'finish';

        if ($request->boolean('skip')) {
            return redirect()->route('install.step', $next);
        }

        $provider = (string) $request->input('provider');
        $class = $this->registry->offered($type)[$provider] ?? null;
        if (! $class) {
            return back()->withErrors(['provider' => 'Pilih provider.']);
        }

        $credentials = [];
        foreach ($class::credentialFields() as $field) {
            $value = trim((string) $request->input("credentials.$provider.{$field->key}", ''));
            if ($value === '' && $field->required) {
                return back()->withInput()->withErrors(['provider' => $field->label.' wajib diisi.']);
            }
            $credentials[$field->key] = $value;
        }

        try {
            $result = $this->registry->make($type, $provider, $credentials)->testConnection();
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['provider' => 'Koneksi gagal: '.$e->getMessage()]);
        }

        if (! $result->ok) {
            return back()->withInput()->withErrors(['provider' => 'Koneksi gagal: '.$result->message]);
        }

        Integration::updateOrCreate(['type' => $type, 'provider' => $provider], [
            'name' => $class::label(), 'credentials' => $credentials, 'is_active' => true,
            'last_tested_at' => now(), 'last_test_ok' => true, 'last_test_message' => $result->message,
        ]);

        return redirect()->route('install.step', $next);
    }

    /**
     * Reinstall onto an old database: the owner may paste the old store's
     * APP_KEY so the saved provider credentials can be read again.
     */
    public function appKey(Request $request): RedirectResponse
    {
        abort_unless(Auth::guard('web')->check(), 403);
        $key = trim((string) $request->input('app_key'));
        $bytes = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        if (! is_string($bytes) || strlen($bytes) !== 32) {
            return back()->withErrors(['app_key' => 'APP_KEY tidak valid. Bentuknya seperti base64:xxxx… (dari .env atau storage/install.json toko lama).']);
        }

        $old = new \Illuminate\Encryption\Encrypter($bytes, config('app.cipher'));
        $sample = Integration::unreadable()->first()?->getRawOriginal('credentials');
        if ($sample === null || \App\Casts\EncryptedCredentials::unreadable($sample, $old)) {
            return back()->withErrors(['app_key' => 'Kunci ini juga tidak bisa membuka kredensial yang tersimpan.']);
        }

        if (! Installer::site()->set(['APP_KEY' => $key])) {
            return back()->withErrors(['app_key' => 'Pengaturan tidak bisa disimpan: folder storage belum bisa ditulis.']);
        }

        // The session cookie was encrypted with the key in use until now.
        return redirect()->route('admin.login')->with('install_notice', 'APP_KEY lama dipakai lagi, kredensial provider terbaca. Masuk sekali lagi untuk melanjutkan.');
    }

    /**
     * Old APP_KEY unknown: drop the credentials nobody can read any more and
     * switch those providers off until they're entered again.
     */
    public function forgetCredentials(): RedirectResponse
    {
        abort_unless(Auth::guard('web')->check(), 403);

        foreach (Integration::unreadable() as $integration) {
            \Illuminate\Support\Facades\DB::table('integrations')->where('id', $integration->id)->update([
                'credentials' => null, 'is_active' => false, 'last_test_ok' => false,
                'last_test_message' => 'Kredensial lama dihapus saat instal ulang (APP_KEY berbeda). Isi ulang lalu aktifkan.',
                'updated_at' => now(),
            ]);
        }
        app(\App\Integrations\ProviderRegistry::class)->forgetActive();
        \App\Support\Redactor::forget();

        return back()->with('ok', 'Kredensial lama dihapus. Isi ulang provider-nya di sini atau nanti di admin → Integrasi.');
    }

    public function finish(): RedirectResponse
    {
        abort_unless($this->currentStep() === 'distributor' && Auth::guard('web')->check(), 403);

        Installer::markInstalled();

        return redirect()->route('admin.login');
    }

    private function signInToContinue(): RedirectResponse
    {
        return redirect()->route('admin.login')->with('install_notice', 'Database ini sudah punya akun admin. Masuk dengan akun itu untuk melanjutkan instalasi.');
    }

    /** First step whose prerequisite isn't satisfied yet. */
    private function currentStep(): string
    {
        if (! Installer::requirementsMet()) {
            return 'requirements';
        }

        try {
            if (! Schema::hasTable('users') || ! Schema::hasTable('option')) {
                return 'database';
            }
            if (! User::exists()) {
                return 'account';
            }
        } catch (Throwable) {
            return 'database';
        }

        return 'distributor';
    }
}
