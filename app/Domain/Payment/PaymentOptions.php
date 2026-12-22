<?php

namespace App\Domain\Payment;

use App\Integrations\Payment\PaymentChannel;
use App\Integrations\ProviderRegistry;
use App\Models\Customer;
use App\Models\Integration;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PaymentOptions
{
    public function __construct(private ProviderRegistry $registry) {}

    /**
     * Channels of every active gateway, filtered for this amount / buyer.
     *
     * @return list<PaymentOption>
     */
    public function for(float $amount, ?Customer $customer = null, bool $allowWallet = true): array
    {
        $options = [];

        foreach (Integration::ofType(Integration::TYPE_PAYMENT)->active()->orderBy('id')->get() as $integration) {
            if ($integration->provider === 'wallet' && (! $customer || ! $allowWallet)) {
                continue;
            }

            $disabled = (array) ($integration->settings['disabled_channels'] ?? []);

            foreach ($this->channels($integration) as $channel) {
                // Switched off by the admin on the gateway's settings page.
                if (in_array($channel->code, $disabled, true)) {
                    continue;
                }
                if ($amount < $channel->minAmount || ($channel->maxAmount !== null && $amount > $channel->maxAmount)) {
                    continue;
                }
                $options[] = new PaymentOption($integration->provider, $channel);
            }
        }

        return $options;
    }

    public function find(string $id, float $amount, ?Customer $customer = null, bool $allowWallet = true): ?PaymentOption
    {
        foreach ($this->for($amount, $customer, $allowWallet) as $option) {
            if ($option->id() === $id) {
                return $option;
            }
        }

        return null;
    }

    /** Cached briefly: a gateway may list its channels over HTTP. @return list<PaymentChannel> */
    private function channels(Integration $integration): array
    {
        $key = "isiplay.payment_channels.{$integration->id}.".$integration->updated_at?->timestamp;

        try {
            return Cache::remember($key, 600, fn () => $this->registry->fromIntegration($integration)->channels());
        } catch (Throwable) {
            return [];
        }
    }
}
