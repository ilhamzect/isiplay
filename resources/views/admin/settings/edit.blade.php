@extends('admin.layouts.app')

@section('title', 'Pengaturan')

@section('content')
    <div class="page-head"><h1>Pengaturan</h1></div>
    @include('admin.partials.flash')

    @php
        $tabs = ['toko' => 'Toko', 'pesanan' => 'Pesanan', 'harga' => 'Harga & Supplier', 'saldo' => 'Saldo & Coin', 'affiliate' => 'Affiliate', 'tampilan' => 'Tema Admin', 'cron' => 'Cron'];
        // After a failed save, open the tab holding the first invalid field.
        $fieldTabs = [
            'store_' => 'toko', 'logo' => 'toko', 'invoice_prefix' => 'pesanan', 'payment_expiry' => 'pesanan', 'auto_refund' => 'pesanan',
            'admin_theme' => 'tampilan', 'tiered' => 'harga', 'default_' => 'harga', 'round_to' => 'harga', 'supplier' => 'harga',
            'topup' => 'saldo', 'coin' => 'saldo', 'affiliate' => 'affiliate',
        ];
        $firstError = $errors->keys()[0] ?? null;
        $errorTab = $firstError ? (collect($fieldTabs)->first(fn ($tab, $prefix) => str_starts_with($firstError, $prefix)) ?? '') : '';
    @endphp

    <div data-tabs data-tab-initial="{{ $errorTab }}">
    <nav class="tabs" role="tablist" aria-label="Bagian pengaturan">
        @foreach ($tabs as $key => $label)
            <button type="button" data-tab="{{ $key }}" aria-controls="tab-{{ $key }}">{{ $label }}</button>
        @endforeach
    </nav>

    <form method="post" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="card card-pad" data-tab-only="toko pesanan harga saldo affiliate tampilan">
        @csrf @method('put')

        <section data-tab-panel="toko" id="tab-toko" role="tabpanel">
        <div class="field"><label>Nama toko</label><input class="input" name="store_name" value="{{ old('store_name', $s['store.name'] ?? config('app.name')) }}" required></div>
        <div class="field"><label>Tagline</label><input class="input" name="store_tagline" value="{{ old('store_tagline', $s['store.tagline'] ?? '') }}"></div>
        <div class="field"><label>WhatsApp CS</label><input class="input" name="store_whatsapp" value="{{ old('store_whatsapp', $s['store.whatsapp'] ?? '') }}"></div>
        <div class="field"><label>Logo</label>
            @if (! empty($s['store.logo']))<img src="{{ upload_url($s['store.logo']) }}" alt="" style="max-height:40px;display:block;margin-bottom:8px">@endif
            <input class="input" name="logo" type="file" accept="image/*">
        </div>

        </section>

        <section data-tab-panel="pesanan" id="tab-pesanan" role="tabpanel" hidden>
        <div class="row-2">
            <div class="field"><label>Prefix invoice</label><input class="input" name="invoice_prefix" maxlength="6" value="{{ old('invoice_prefix', $s['order.invoice_prefix'] ?? 'IP') }}" required></div>
            <div class="field"><label>Batas bayar (menit)</label><input class="input" name="payment_expiry_minutes" type="number" min="5" max="1440" value="{{ old('payment_expiry_minutes', $s['order.payment_expiry_minutes'] ?? 60) }}" required></div>
        </div>
        <div class="field"><label class="check"><input type="checkbox" name="auto_refund_to_balance" value="1" @checked(old('auto_refund_to_balance', $s['order.auto_refund_to_balance'] ?? true))> Refund otomatis ke saldo saat semua distributor gagal</label></div>

        </section>

        <section data-tab-panel="tampilan" id="tab-tampilan" role="tabpanel" hidden>
        <p class="muted" style="margin-bottom:16px">Tampilan panel admin ini saja, tidak mengubah toko. Klik untuk mencoba, lalu Simpan.</p>
        <div class="at-grid" id="theme-grid">
            @foreach (config('isiplay.admin_themes') as $key => $theme)
                <label class="at-card">
                    <input type="radio" name="admin_theme" value="{{ $key }}" @checked(old('admin_theme', $s['admin.theme'] ?? 'editorial') === $key)>
                    <span class="theme-preview" data-preview="{{ $key }}" aria-hidden="true">
                        <span class="pv-side"><b></b><i class="on"></i><i></i><i></i><i></i></span>
                        <span class="pv-main">
                            <span class="pv-top"><i></i><u></u></span>
                            <span class="pv-body">
                                <span class="pv-title"></span>
                                <span class="pv-row">
                                    <span class="pv-card"><i></i><i></i><span class="pv-btn"></span></span>
                                    <span class="pv-block"></span>
                                </span>
                            </span>
                        </span>
                    </span>
                    <span class="at-meta"><span class="at-name">{{ $theme['label'] }}</span><span class="at-now">Dipilih</span></span>
                </label>
            @endforeach
        </div>
        <script>
            document.getElementById('theme-grid').addEventListener('change', e => { document.documentElement.dataset.theme = e.target.value; });
        </script>

        </section>

        <section data-tab-panel="harga" id="tab-harga" role="tabpanel" hidden>
        <div class="field"><label class="check"><input type="checkbox" name="tiered_markup" value="1" @checked(old('tiered_markup', ! empty($s['pricing.tiers'])))> Markup bertingkat ({{ collect(config('isiplay.markup_tiers'))->map(fn ($t) => rtrim(rtrim(number_format($t['percent'], 1, ',', ''), '0'), ',').'%')->implode(' → ') }}), menggantikan markup default</label></div>
        <div class="row-3">
            <div class="field"><label>Markup default (%)</label><input class="input" name="default_markup_percent" type="number" min="0" step="0.1" value="{{ old('default_markup_percent', $s['pricing.default_markup_percent'] ?? 0) }}" required></div>
            <div class="field"><label>Profit minimum (Rp)</label><input class="input" name="default_min_profit" type="number" min="0" step="1" value="{{ old('default_min_profit', $s['pricing.default_min_profit'] ?? 0) }}"></div>
            <div class="field"><label>Pembulatan</label>
                <select class="input" name="round_to">
                    @foreach ([1, 10, 50, 100, 500, 1000] as $r)<option value="{{ $r }}" @selected((int) old('round_to', $s['pricing.round_to'] ?? 1) === $r)>{{ $r === 1 ? 'Tidak dibulatkan' : 'Ke atas, kelipatan '.number_format($r, 0, ',', '.') }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="field"><label>Pilih supplier</label>
            <select class="input" name="supplier_strategy">
                <option value="priority" @selected(old('supplier_strategy', $s['catalog.supplier_strategy'] ?? 'priority') === 'priority')>Urutan prioritas</option>
                <option value="cheapest" @selected(old('supplier_strategy', $s['catalog.supplier_strategy'] ?? 'priority') === 'cheapest')>Modal termurah</option>
            </select>
        </div>

        </section>

        <section data-tab-panel="saldo" id="tab-saldo" role="tabpanel" hidden>
        <div class="field"><label class="check"><input type="checkbox" name="topup_enabled" value="1" @checked(old('topup_enabled', $s['wallet.topup_enabled'] ?? true))> Pelanggan bisa top up saldo</label></div>
        <div class="row-2">
            <div class="field"><label>Top up minimum (Rp)</label><input class="input" name="topup_min" type="number" min="1000" step="1000" value="{{ old('topup_min', $s['wallet.topup_min'] ?? 10000) }}" required></div>
            <div class="field"><label>Top up maksimum (Rp)</label><input class="input" name="topup_max" type="number" min="1000" step="1000" value="{{ old('topup_max', $s['wallet.topup_max'] ?? 5000000) }}" required></div>
        </div>
        <div class="row-2">
            <div class="field"><label>Coin per pesanan (% dari harga)</label><input class="input" name="coin_percent" type="number" min="0" max="100" step="0.1" value="{{ old('coin_percent', $s['rewards.coin_percent'] ?? 0) }}" required></div>
            <div class="field"><label>Minimal tukar coin</label><input class="input" name="coin_redeem_min" type="number" min="1" value="{{ old('coin_redeem_min', $s['rewards.coin_redeem_min'] ?? 1000) }}" required></div>
        </div>
        <div class="field"><label class="check"><input type="checkbox" name="coin_redeem" value="1" @checked(old('coin_redeem', $s['rewards.coin_redeem'] ?? true))> Coin bisa ditukar ke saldo (1 coin = Rp 1)</label></div>

        </section>

        <section data-tab-panel="affiliate" id="tab-affiliate" role="tabpanel" hidden>
        <div class="field"><label class="check"><input type="checkbox" name="affiliate_enabled" value="1" @checked(old('affiliate_enabled', $s['affiliate.enabled'] ?? false))> Aktifkan program affiliate</label></div>
        <div class="row-2">
            <div class="field"><label>Komisi (%)</label><input class="input" name="affiliate_percent" type="number" min="0" max="100" step="0.1" value="{{ old('affiliate_percent', $s['affiliate.percent'] ?? 0) }}" required></div>
            <div class="field"><label>Dihitung dari</label>
                <select class="input" name="affiliate_base">
                    <option value="profit" @selected(old('affiliate_base', $s['affiliate.base'] ?? 'profit') === 'profit')>Profit pesanan</option>
                    <option value="price" @selected(old('affiliate_base', $s['affiliate.base'] ?? 'profit') === 'price')>Harga jual</option>
                </select>
            </div>
        </div>

        </section>

        <div class="tab-actions"><button class="btn btn-primary" type="submit">Simpan</button></div>
    </form>

    <section class="card card-pad" id="cron" data-tab-panel="cron" role="tabpanel" hidden>
        <div class="side-row" style="margin-bottom:8px">
            <h3>Cron (tugas terjadwal)</h3>
            @if (\App\Support\WebCron::cronActive())
                <span class="badge badge-success">Aktif · {{ \Illuminate\Support\Carbon::createFromTimestamp(\App\Support\WebCron::lastCronRun())->diffForHumans() }}</span>
            @else
                <span class="badge">Belum terpasang</span>
            @endif
        </div>
        <p class="muted" style="margin-bottom:12px">Cron mengecek pembayaran, status pesanan, dan sinkron harga distributor setiap menit. Tanpa cron toko tetap jalan, tapi pengecekan hanya terjadi saat ada pengunjung.</p>
        @include('admin.partials.cron-setup', ['regenerate' => true])
    </section>
    </div>
@endsection
