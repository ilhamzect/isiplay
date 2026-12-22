<?php

namespace App\Http\Controllers\Store;

use App\Domain\Ordering\CheckoutException;
use App\Domain\Ordering\CheckoutService;
use App\Domain\Payment\PaymentOptions;
use App\Domain\Wallet\InsufficientBalance;
use App\Domain\Wallet\WalletService;
use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Models\MembershipLevel;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Logged-in buyer: top up balance, upgrade membership, redeem coin, affiliate. */
class WalletController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function topupForm(Request $request, PaymentOptions $options): View
    {
        abort_unless($this->settings->get('wallet.topup_enabled', true), 404);

        return view('store.account.topup', [
            'customer' => $request->user('customer'),
            'min' => (float) $this->settings->get('wallet.topup_min', 10000),
            'max' => (float) $this->settings->get('wallet.topup_max', 5000000),
            'paymentOptions' => $options->for(0, $request->user('customer'), allowWallet: false),
        ]);
    }

    public function topup(Request $request, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'payment' => ['required', 'string', 'max:80'],
        ]);

        try {
            $order = $checkout->placeTopup($request->user('customer'), (float) $data['amount'], $data['payment']);
        } catch (CheckoutException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('store.order', $order->invoice);
    }

    public function membership(Request $request, PaymentOptions $options): View
    {
        $customer = $request->user('customer')->load('membershipLevel');

        return view('store.account.membership', [
            'customer' => $customer,
            'levels' => MembershipLevel::where('is_active', true)->orderBy('rank')->get(),
            'paymentOptions' => $options->for(0, $customer),
        ]);
    }

    public function upgrade(Request $request, MembershipLevel $level, CheckoutService $checkout): RedirectResponse
    {
        $data = $request->validate(['payment' => ['required', 'string', 'max:80']]);

        try {
            $order = $checkout->placeUpgrade($request->user('customer')->load('membershipLevel'), $level, $data['payment']);
        } catch (CheckoutException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->route('store.order', $order->invoice);
    }

    /** 1 coin = Rp 1 of balance. */
    public function redeemCoin(Request $request, WalletService $wallet): RedirectResponse
    {
        abort_unless($this->settings->get('rewards.coin_redeem', true), 404);

        $min = (int) $this->settings->get('rewards.coin_redeem_min', 1000);
        $data = $request->validate(['coin' => ['required', 'integer', 'min:'.$min]], [
            'coin.min' => 'Minimal penukaran '.number_format($min, 0, ',', '.').' coin.',
        ]);

        /** @var Customer $customer */
        $customer = $request->user('customer');

        try {
            DB::transaction(function () use ($wallet, $customer, $data) {
                $wallet->debit($customer, WalletService::COIN, (float) $data['coin'], 'redeem', description: 'Tukar coin ke saldo');
                $wallet->credit($customer, WalletService::BALANCE, (float) $data['coin'], 'redeem', description: 'Penukaran coin');
            });
        } catch (InsufficientBalance) {
            return back()->withErrors(['coin' => 'Coin tidak cukup.']);
        }

        return back()->with('ok', 'Coin berhasil ditukar ke saldo.');
    }

    public function affiliate(Request $request): View
    {
        abort_unless($this->settings->get('affiliate.enabled', false), 404);

        $customer = $request->user('customer');

        return view('store.account.affiliate', [
            'customer' => $customer,
            'link' => route('home', ['ref' => $customer->referral_code]),
            'percent' => (float) $this->settings->get('affiliate.percent', 0),
            'base' => $this->settings->get('affiliate.base', 'profit'),
            'referrals' => Customer::where('referred_by', $customer->id)->count(),
            'earned' => (float) AffiliateCommission::where('customer_id', $customer->id)->where('status', 'paid')->sum('amount'),
            'commissions' => AffiliateCommission::with('order:id,product_name,created_at')->where('customer_id', $customer->id)->latest('id')->limit(30)->get(),
        ]);
    }
}
