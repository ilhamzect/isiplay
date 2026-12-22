<?php

namespace App\Integrations;

use App\Integrations\Distributor\Digiflazz\DigiflazzDistributor;
use App\Integrations\Distributor\DistributorProvider;
use App\Integrations\Distributor\Manual\ManualDistributor;
use App\Integrations\Distributor\VCGamers\VCGamersDistributor;
use App\Integrations\Distributor\VipReseller\VipResellerDistributor;
use App\Integrations\Notification\Fonnte\FonnteNotification;
use App\Integrations\Notification\Gmail\GmailNotification;
use App\Integrations\Notification\Smtp\SmtpNotification;
use App\Integrations\Payment\Manual\ManualTransferGateway;
use App\Integrations\Payment\Midtrans\MidtransGateway;
use App\Integrations\Payment\PaymentGateway;
use App\Integrations\Payment\Wallet\WalletGateway;
use App\Integrations\Payment\Winpay\WinpayGateway;
use App\Integrations\Payment\Xendit\XenditGateway;
use App\Integrations\Support\Provider;
use App\Models\Integration;
use InvalidArgumentException;

/**
 * Maps provider keys to classes and builds configured instances from the
 * `integrations` table. New adapters are added to $providers below.
 */
class ProviderRegistry
{
    /** @var array<string, array<string, class-string<Provider>>> */
    /** @var array<string, list<string>> */
    private array $activeKeys = [];

    private array $providers = [
        Integration::TYPE_DISTRIBUTOR => [
            'digiflazz' => DigiflazzDistributor::class,
            'vcg' => VCGamersDistributor::class,
            'vip' => VipResellerDistributor::class,
            'manual' => ManualDistributor::class,
        ],
        Integration::TYPE_PAYMENT => [
            'midtrans' => MidtransGateway::class,
            'winpay' => WinpayGateway::class,
            'xendit' => XenditGateway::class,
            'manual' => ManualTransferGateway::class,
            'wallet' => WalletGateway::class,
        ],
        Integration::TYPE_NOTIFICATION => [
            'fonnte' => FonnteNotification::class,
            'gmail' => GmailNotification::class,
            'smtp' => SmtpNotification::class,
        ],
    ];

    /** @param class-string<Provider> $class */
    public function register(string $type, string $class): void
    {
        $this->providers[$type][$class::key()] = $class;
    }

    /**
     * Adapters that stay in the code (and keep working for stores already
     * using them) but aren't offered for new setups yet.
     */
    private const HIDDEN = [
        Integration::TYPE_DISTRIBUTOR => ['vip'],
    ];

    /**
     * Announced, not built yet: listed with a "Segera" badge, can't be set up.
     * Remove the entry once its adapter is in $providers.
     */
    private const COMING_SOON = [
        Integration::TYPE_PAYMENT => ['doku' => 'DOKU'],
    ];

    /** @return array<string, string> key => label, without what is available already (e.g. from an add-on) */
    public function comingSoon(string $type): array
    {
        return array_diff_key(self::COMING_SOON[$type] ?? [], $this->available($type));
    }

    /** @return array<string, class-string<Provider>> */
    public function available(string $type): array
    {
        return $this->providers[$type] ?? [];
    }

    /**
     * What the installer and admin → Sistem list: available() without the
     * hidden adapters, unless this store already has one configured.
     *
     * @return array<string, class-string<Provider>>
     */
    public function offered(string $type): array
    {
        $hidden = self::HIDDEN[$type] ?? [];
        if ($hidden === []) {
            return $this->available($type);
        }
        $configured = Integration::where('type', $type)->whereIn('provider', $hidden)->pluck('provider')->all();

        return array_filter($this->available($type), fn ($key) => ! in_array($key, $hidden, true) || in_array($key, $configured, true), ARRAY_FILTER_USE_KEY);
    }

    public function make(string $type, string $key, array $credentials = [], array $settings = []): Provider
    {
        $class = $this->providers[$type][$key] ?? throw new InvalidArgumentException("Unknown {$type} provider [{$key}].");

        return app($class)->configure($credentials, $settings);
    }

    public function fromIntegration(Integration $integration): Provider
    {
        return $this->make($integration->type, $integration->provider, $integration->credentials ?? [], $integration->settings ?? []);
    }

    public function distributor(string $key): DistributorProvider
    {
        return $this->resolveActive(Integration::TYPE_DISTRIBUTOR, $key);
    }

    public function payment(string $key): PaymentGateway
    {
        return $this->resolveActive(Integration::TYPE_PAYMENT, $key);
    }

    /** @return list<string> */
    public function activeKeys(string $type): array
    {
        // Asked once per product on catalog pages; the answer only changes when an integration is saved.
        return $this->activeKeys[$type] ??= Integration::ofType($type)->active()->pluck('provider')->all();
    }

    /** Called by the Integration model whenever a row changes. */
    public function forgetActive(): void
    {
        $this->activeKeys = [];
    }

    private function resolveActive(string $type, string $key): Provider
    {
        $integration = Integration::ofType($type)->active()->where('provider', $key)->first()
            ?? throw new InvalidArgumentException("{$type} provider [{$key}] is not active.");

        return $this->fromIntegration($integration);
    }
}
