<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use App\Support\WebCron;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(Settings $settings): View
    {
        return view('admin.settings.edit', ['s' => $settings->all()]);
    }

    public function regenerateCronToken(): RedirectResponse
    {
        WebCron::regenerateToken();

        return redirect()->to(route('admin.settings.edit').'#cron')->with('ok', 'URL cron baru dibuat. Ganti URL di layanan cron Anda.');
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:80'],
            'store_tagline' => ['nullable', 'string', 'max:160'],
            'store_whatsapp' => ['nullable', 'string', 'max:30'],
            'logo' => ['nullable', 'image', 'max:1024'],
            'invoice_prefix' => ['required', 'alpha_num', 'max:6'],
            'payment_expiry_minutes' => ['required', 'integer', 'between:5,1440'],
            'default_markup_percent' => ['required', 'numeric', 'between:0,500'],
            'default_min_profit' => ['nullable', 'numeric', 'min:0'],
            'round_to' => ['required', Rule::in([1, 10, 50, 100, 500, 1000])],
            'supplier_strategy' => ['required', Rule::in(['priority', 'cheapest'])],
            'topup_min' => ['required', 'integer', 'min:1000'],
            'topup_max' => ['required', 'integer', 'gte:topup_min'],
            'coin_percent' => ['required', 'numeric', 'between:0,100'],
            'coin_redeem_min' => ['required', 'integer', 'min:1'],
            'affiliate_percent' => ['required', 'numeric', 'between:0,100'],
            'affiliate_base' => ['required', Rule::in(['profit', 'price'])],
            'admin_theme' => ['nullable', Rule::in(array_keys(config('isiplay.admin_themes')))],
        ]);

        $values = [
            'store.name' => $data['store_name'],
            'store.tagline' => $data['store_tagline'] ?? '',
            'store.whatsapp' => $data['store_whatsapp'] ?? '',
            'order.invoice_prefix' => strtoupper($data['invoice_prefix']),
            'order.payment_expiry_minutes' => (int) $data['payment_expiry_minutes'],
            'order.auto_refund_to_balance' => $request->boolean('auto_refund_to_balance'),
            'pricing.default_markup_percent' => (float) $data['default_markup_percent'],
            'pricing.default_min_profit' => (float) ($data['default_min_profit'] ?? 0),
            'admin.theme' => $data['admin_theme'] ?? 'editorial',
            'pricing.round_to' => (int) $data['round_to'],
            'pricing.tiers' => $request->boolean('tiered_markup') ? config('isiplay.markup_tiers') : [],
            'catalog.supplier_strategy' => $data['supplier_strategy'],
            'wallet.topup_enabled' => $request->boolean('topup_enabled'),
            'wallet.topup_min' => (int) $data['topup_min'],
            'wallet.topup_max' => (int) $data['topup_max'],
            'rewards.coin_percent' => (float) $data['coin_percent'],
            'rewards.coin_redeem' => $request->boolean('coin_redeem'),
            'rewards.coin_redeem_min' => (int) $data['coin_redeem_min'],
            'affiliate.enabled' => $request->boolean('affiliate_enabled'),
            'affiliate.percent' => (float) $data['affiliate_percent'],
            'affiliate.base' => $data['affiliate_base'],
        ];

        if ($request->hasFile('logo')) {
            if ($old = $settings->get('store.logo')) {
                Storage::disk('uploads')->delete($old);
            }
            $values['store.logo'] = $request->file('logo')->store('brand', 'uploads');
        }

        $settings->setMany($values);

        return back()->with('ok', 'Pengaturan disimpan.');
    }
}
