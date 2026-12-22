<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Distributor\DistributorProvider;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\ProviderRegistry;
use App\Integrations\Support\TestResult;
use App\Jobs\ImportCatalog;
use App\Models\CatalogSyncLog;
use App\Models\Integration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class IntegrationController extends Controller
{
    private const TYPES = [
        'distributor' => 'Distributor',
        'payment' => 'Payment Gateway',
        'notification' => 'Notifikasi',
    ];

    public function __construct(private ProviderRegistry $registry) {}

    public function index(string $type): View
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        $saved = Integration::ofType($type)->get()->keyBy('provider');

        return view('admin.integrations.index', [
            'type' => $type,
            'title' => self::TYPES[$type],
            'providers' => collect($this->registry->offered($type))->map(fn ($class, $key) => [
                'key' => $key,
                'label' => $class::label(),
                'integration' => $saved->get($key),
            ]),
            'comingSoon' => $this->registry->comingSoon($type),
        ]);
    }

    public function edit(string $type, string $provider): View
    {
        $class = $this->registry->offered($type)[$provider] ?? abort(404);
        $integration = Integration::firstOrNew(['type' => $type, 'provider' => $provider]);

        return view('admin.integrations.edit', [
            'type' => $type,
            'provider' => $provider,
            'label' => $class::label(),
            'fields' => $class::credentialFields(),
            'integration' => $integration,
            'webhookUrl' => match ($type) {
                'payment' => route('webhooks.payment', $provider),
                'distributor' => route('webhooks.distributor', $provider),
                default => null,
            },
            'logs' => $type === 'distributor' ? CatalogSyncLog::where('distributor', $provider)->latest()->limit(5)->get() : collect(),
            'channels' => $this->channels($type, $provider, $integration),
        ]);
    }

    /**
     * Payment channels of a connected gateway, for the on/off switches.
     * Null = nothing to list (not a gateway with channels, or not connected yet).
     *
     * @return list<PaymentChannel>|null
     */
    private function channels(string $type, string $provider, Integration $integration): ?array
    {
        if ($type !== Integration::TYPE_PAYMENT || in_array($provider, ['manual', 'wallet'], true) || ! $integration->exists || ! $integration->last_test_ok) {
            return null;
        }

        try {
            return $this->registry->fromIntegration($integration)->channels();
        } catch (Throwable) {
            return [];
        }
    }

    /** The switch on the settings page. Only a connection that tested fine can be switched on. */
    public function setActive(Request $request, string $type, string $provider): JsonResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $integration = Integration::where(['type' => $type, 'provider' => $provider])->first();

        if ($data['active'] && (! $integration || ! $integration->last_test_ok)) {
            return response()->json(['message' => 'Simpan dan tes koneksi dulu sampai berhasil.'], 422);
        }

        $integration?->update(['is_active' => (bool) $data['active']]);

        return response()->json(['active' => (bool) $integration?->is_active]);
    }

    /** Switch one payment channel of a gateway on or off. */
    public function setChannel(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:80'], 'enabled' => ['required', 'boolean']]);
        $integration = Integration::where(['type' => Integration::TYPE_PAYMENT, 'provider' => $provider])->firstOrFail();

        $known = array_map(fn ($c) => $c->code, $this->channels(Integration::TYPE_PAYMENT, $provider, $integration) ?? []);
        if (! in_array($data['code'], $known, true)) {
            return response()->json(['message' => 'Channel tidak dikenal.'], 422);
        }

        $disabled = array_values(array_diff((array) ($integration->settings['disabled_channels'] ?? []), [$data['code']]));
        if (! $data['enabled']) {
            $disabled[] = $data['code'];
        }

        $integration->update(['settings' => ['disabled_channels' => $disabled] + ($integration->settings ?? [])]);

        return response()->json(['enabled' => (bool) $data['enabled'], 'active' => count($known) - count(array_intersect($disabled, $known))]);
    }

    public function update(Request $request, string $type, string $provider): RedirectResponse
    {
        $class = $this->registry->offered($type)[$provider] ?? abort(404);
        $integration = Integration::firstOrNew(['type' => $type, 'provider' => $provider]);

        $credentials = $integration->credentials ?? [];
        foreach ($class::credentialFields() as $field) {
            $value = trim((string) $request->input("credentials.{$field->key}", ''));

            // Secrets are never echoed back into the form; blank means "keep".
            if ($value === '' && in_array($field->type, ['password', 'secret_text'], true) && isset($credentials[$field->key])) {
                continue;
            }
            if ($value === '' && $field->required) {
                return back()->withInput()->withErrors(["credentials.{$field->key}" => $field->label.' wajib diisi.']);
            }
            $credentials[$field->key] = $value;
        }

        $settings = $integration->settings ?? [];
        if ($type === 'payment' && $provider === 'manual') {
            $settings['accounts'] = collect($request->input('accounts', []))
                ->filter(fn ($a) => trim($a['bank'] ?? '') !== '' && trim($a['number'] ?? '') !== '')
                ->values()
                ->map(fn ($a, $i) => [
                    'code' => 'acc'.($i + 1),
                    'bank' => trim($a['bank']),
                    'number' => trim($a['number']),
                    'holder' => trim($a['holder'] ?? ''),
                ])->all();
        }

        $integration->fill(['credentials' => $credentials, 'settings' => $settings, 'name' => $class::label()]);

        try {
            $result = $this->registry->make($type, $provider, $credentials, $settings)->testConnection();
        } catch (Throwable $e) {
            $result = TestResult::fail($e->getMessage());
        }

        $integration->fill([
            'last_tested_at' => now(),
            'last_test_ok' => $result->ok,
            'last_test_message' => $result->message,
            // Only a working connection can be active.
            // The on/off switch lives beside the form now; saving keeps its state.
            'is_active' => $result->ok && ($request->has('is_active') ? $request->boolean('is_active') : (bool) $integration->is_active),
        ])->save();

        return redirect()->route('admin.integrations.edit', [$type, $provider])
            ->with($result->ok ? 'ok' : 'error', $result->ok ? 'Tersimpan. '.$result->message : 'Koneksi gagal: '.$result->message);
    }

    public function games(string $provider): View
    {
        $distributor = $this->distributor($provider);

        try {
            $games = $distributor->games();
            $error = null;
        } catch (Throwable $e) {
            $games = [];
            $error = $e->getMessage();
        }

        return view('admin.integrations.import', ['provider' => $provider, 'games' => $games, 'error' => $error]);
    }

    public function import(Request $request, string $provider): RedirectResponse
    {
        $this->distributor($provider);
        $games = array_values(array_filter((array) $request->input('games', []), 'is_string'));

        if ($games === [] && ! $request->boolean('all')) {
            return back()->with('error', 'Pilih minimal satu game.');
        }

        ImportCatalog::dispatch($provider, $request->boolean('all') ? null : $games);

        return redirect()->route('admin.integrations.edit', ['distributor', $provider])
            ->with('ok', 'Import katalog dijalankan. Lihat riwayat sinkronisasi di bawah.');
    }

    private function distributor(string $provider): DistributorProvider
    {
        try {
            return $this->registry->distributor($provider);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
    }
}
