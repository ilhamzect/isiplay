<?php

namespace App\Domain\Rewards;

use App\Domain\Wallet\InsufficientBalance;
use App\Domain\Wallet\WalletService;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Models\MembershipLevel;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * What a buyer (and their referrer) earns from a successful game order:
 * total-spend progress, automatic level upgrade, coin, affiliate commission.
 * Everything here is idempotent per order and undone by reverse().
 */
class RewardService
{
    public function __construct(
        private WalletService $wallet,
        private Settings $settings,
    ) {}

    public function grant(Order $order): void
    {
        $customer = $order->customer;
        if (! $order->isPurchase() || ! $customer) {
            return;
        }

        DB::transaction(function () use ($order, $customer) {
            // The meta flag makes a replayed OrderCompleted a no-op.
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($locked->meta['rewarded'] ?? false) {
                return;
            }
            $locked->forceFill(['meta' => ['rewarded' => true] + ($locked->meta ?? [])])->save();

            $customer->increment('total_spend', (float) $order->price);
            $this->autoUpgrade($customer->refresh());
            $this->coin($order, $customer);
            $this->commission($order, $customer);
        });
    }

    /** Take back what grant() gave, when a delivered order is refunded. */
    public function reverse(Order $order): void
    {
        $customer = $order->customer;
        if (! $order->isPurchase() || ! $customer || ! ($order->meta['rewarded'] ?? false)) {
            return;
        }

        DB::transaction(function () use ($order, $customer) {
            $order->forceFill(['meta' => ['rewarded' => false] + $order->meta])->save();
            $customer->decrement('total_spend', min((float) $customer->total_spend, (float) $order->price));

            $coin = WalletTransaction::where('reference_type', $order->getMorphClass())->where('reference_id', $order->id)
                ->where('wallet', WalletService::COIN)->where('reason', 'reward')->first();
            if ($coin) {
                $this->takeBack($customer, WalletService::COIN, (float) $coin->amount, $order, 'Pembatalan coin '.$order->invoice);
            }

            $commission = AffiliateCommission::where('order_id', $order->id)->where('status', 'paid')->first();
            if ($commission) {
                $commission->update(['status' => 'cancelled']);
                if ($referrer = $commission->customer) {
                    $this->takeBack($referrer, WalletService::BALANCE, (float) $commission->amount, $order, 'Pembatalan komisi '.$order->invoice);
                }
            }
        });
    }

    /** Move the customer to the best level their total spend qualifies for. Never downgrades. */
    public function autoUpgrade(Customer $customer): void
    {
        $level = MembershipLevel::where('is_active', true)
            ->whereNotNull('min_total_spend')
            ->where('min_total_spend', '<=', $customer->total_spend)
            ->orderByDesc('rank')->first();

        if ($level && $level->rank > ($customer->membershipLevel?->rank ?? -1)) {
            $customer->update(['membership_level_id' => $level->id]);
        }
    }

    private function coin(Order $order, Customer $customer): void
    {
        $amount = floor((float) $order->price * (float) $this->settings->get('rewards.coin_percent', 0) / 100);

        if ($amount >= 1) {
            $this->wallet->credit($customer, WalletService::COIN, $amount, 'reward', $order, 'Coin dari '.$order->invoice);
        }
    }

    private function commission(Order $order, Customer $customer): void
    {
        $referrer = $customer->referrer;
        if (! $this->settings->get('affiliate.enabled', false) || ! $referrer || $referrer->status !== 'active') {
            return;
        }

        $base = $this->settings->get('affiliate.base', 'profit') === 'price' ? (float) $order->price : max(0, $order->profit());
        $amount = floor($base * (float) $this->settings->get('affiliate.percent', 0) / 100);

        if ($amount < 1 || AffiliateCommission::where('order_id', $order->id)->exists()) {
            return;
        }

        AffiliateCommission::create(['customer_id' => $referrer->id, 'order_id' => $order->id, 'amount' => $amount, 'status' => 'paid']);
        $this->wallet->credit($referrer, WalletService::BALANCE, $amount, 'commission', $order, 'Komisi affiliate '.$order->invoice);
    }

    /** Debit as much as the wallet still holds — a spent reward can't push it negative. */
    private function takeBack(Customer $customer, string $wallet, float $amount, Order $order, string $description): void
    {
        $amount = min($amount, (float) $customer->refresh()->{$wallet});
        if ($amount <= 0) {
            return;
        }

        try {
            $this->wallet->debit($customer, $wallet, $amount, 'adjustment', $order, $description);
        } catch (InsufficientBalance) {
            // spent in the meantime — nothing left to take
        }
    }
}
