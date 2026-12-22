<?php

namespace App\Http\Controllers\Store;

use App\Domain\Ordering\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MembershipLevel;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function showLogin(): View
    {
        return view('store.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::guard('customer')->attempt($data + ['status' => 'active'], true)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        $request->session()->regenerate();
        Auth::guard('customer')->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('store.account'));
    }

    public function showRegister(): View
    {
        return view('store.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:customers,email'],
            'phone' => ['required', 'string', 'regex:/^[0-9+][0-9]{8,15}$/', 'unique:customers,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'ref' => ['nullable', 'string', 'max:20'],
        ]);

        $customer = Customer::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
            'membership_level_id' => MembershipLevel::default()?->id,
            'referral_code' => $this->referralCode(),
            'referred_by' => ($ref = $data['ref'] ?? $request->session()->get('referral_code'))
                ? Customer::where('referral_code', strtoupper($ref))->where('status', 'active')->value('id') : null,
        ]);

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->route('store.account');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /** Member dashboard. */
    public function account(Request $request): View
    {
        $customer = $request->user('customer')->load('membershipLevel');
        $purchases = $customer->orders()->where('type', Order::TYPE_PURCHASE)->where('status', OrderStatus::Success->value);

        return view('store.account', [
            'customer' => $customer,
            'totalOrders' => (clone $purchases)->count(),
            'monthlySpend' => (float) (clone $purchases)->where('created_at', '>=', now()->startOfMonth())->sum('price'),
        ]);
    }

    public function transactions(Request $request): View
    {
        return view('store.account.transactions', [
            'customer' => $request->user('customer'),
            'orders' => $request->user('customer')->orders()->latest('id')->paginate(15),
        ]);
    }

    public function mutations(Request $request): View
    {
        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $start = isset($data['start_date']) ? Carbon::parse($data['start_date'])->startOfDay() : now()->subDays(30)->startOfDay();
        $end = isset($data['end_date']) ? Carbon::parse($data['end_date'])->endOfDay() : now()->endOfDay();

        return view('store.account.mutations', [
            'customer' => $request->user('customer'),
            'start' => $start,
            'end' => $end,
            'transactions' => $request->user('customer')->walletTransactions()
                ->whereBetween('created_at', [$start, $end])->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function settings(Request $request): View
    {
        return view('store.account.settings', ['customer' => $request->user('customer')]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^[0-9+][0-9]{8,15}$/', 'unique:customers,phone,'.$customer->id],
            'current_password' => ['nullable', 'required_with:password', 'current_password:customer'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);

        $customer->update(array_filter([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'password' => $data['password'] ?? null,
        ]));

        return back()->with('ok', 'Profil disimpan.');
    }

    private function referralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Customer::where('referral_code', $code)->exists());

        return $code;
    }
}
