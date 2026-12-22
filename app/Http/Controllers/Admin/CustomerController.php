<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Wallet\InsufficientBalance;
use App\Domain\Wallet\WalletService;
use App\Http\Controllers\Admin\Concerns\SortsTable;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MembershipLevel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    use SortsTable;

    public function index(Request $request): View
    {
        $customers = Customer::with('membershipLevel')
            ->when($request->q, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
            ->tap(fn ($q) => $this->sortTable($q, $request, [
                'name' => 'name', 'balance' => 'balance',
                'spend' => 'total_spend', 'status' => 'status', 'joined' => 'created_at',
            ], 'joined'))
            ->paginate(30)->withQueryString();

        return view('admin.customers.index', compact('customers'));
    }

    public function show(Customer $customer): View
    {
        return view('admin.customers.show', [
            'customer' => $customer->load('membershipLevel'),
            'levels' => MembershipLevel::orderBy('rank')->get(),
            'transactions' => $customer->walletTransactions()->latest('id')->limit(30)->get(),
            'orders' => $customer->orders()->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'membership_level_id' => ['nullable', 'exists:membership_levels,id'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);

        $customer->update($data);

        return back()->with('ok', 'Pelanggan disimpan.');
    }

    public function adjust(Request $request, Customer $customer, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'wallet' => ['required', Rule::in(['balance', 'coin'])],
            'direction' => ['required', Rule::in(['credit', 'debit'])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:200'],
        ]);

        try {
            $wallet->{$data['direction']}($customer, $data['wallet'], (float) $data['amount'], 'adjustment', null, $data['description'], $request->user()->id);
        } catch (InsufficientBalance) {
            return back()->with('error', 'Saldo pelanggan tidak cukup untuk dikurangi sebesar itu.');
        }

        return back()->with('ok', 'Saldo disesuaikan.');
    }
}
