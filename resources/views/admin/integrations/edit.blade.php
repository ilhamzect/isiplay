@extends('admin.layouts.app')

@section('title', $label)

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.integrations.index', $type) }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $label }}</h1>
        @if ($type === 'distributor' && $integration->is_active && $provider !== 'manual')
            <a class="btn btn-primary" href="{{ route('admin.integrations.games', $provider) }}">Import Katalog</a>
        @endif
    </div>
    @include('admin.partials.flash')

    <div class="split">
    @if ($integration->exists && $integration->credentialsUnreadable())
        <div class="alert alert-error">Kredensial yang tersimpan dibuat dengan APP_KEY lain (toko diinstal ulang) dan tidak bisa dibaca. Isi ulang semua kolom di bawah.</div>
    @endif
    <form method="post" action="{{ route('admin.integrations.update', [$type, $provider]) }}" class="card card-pad">
        @csrf
        @method('put')

        @foreach ($fields as $field)
            <div class="field">
                <label for="c-{{ $field->key }}">{{ $field->label }}</label>
                @if ($field->type === 'select')
                    <select class="input" id="c-{{ $field->key }}" name="credentials[{{ $field->key }}]">
                        @foreach ($field->options as $value => $text)
                            <option value="{{ $value }}" @selected(old("credentials.{$field->key}", $integration->credentials[$field->key] ?? '') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                @elseif ($field->type === 'secret_text')
                    <textarea class="input" id="c-{{ $field->key }}" name="credentials[{{ $field->key }}]" rows="6" autocomplete="off" spellcheck="false" style="font-family:ui-monospace,monospace;font-size:12px"
                              placeholder="{{ isset($integration->credentials[$field->key]) ? '•••••••• (tersimpan)' : '-----BEGIN RSA PRIVATE KEY-----' }}"></textarea>
                @elseif ($field->type === 'password')
                    <input class="input" id="c-{{ $field->key }}" type="password" name="credentials[{{ $field->key }}]" autocomplete="new-password"
                           placeholder="{{ isset($integration->credentials[$field->key]) ? '•••••••• (tersimpan)' : '' }}">
                @else
                    <input class="input" id="c-{{ $field->key }}" type="text" name="credentials[{{ $field->key }}]"
                           value="{{ old("credentials.{$field->key}", $integration->credentials[$field->key] ?? '') }}">
                @endif
                @if ($field->help)<div class="hint">{{ $field->help }}</div>@endif
            </div>
        @endforeach

        @if ($type === 'payment' && $provider === 'manual')
            <div class="field">
                <label>Rekening tujuan</label>
                @php($accounts = array_pad($integration->settings['accounts'] ?? [], 3, []))
                @foreach ($accounts as $i => $acc)
                    <div class="row-3">
                        <input class="input" name="accounts[{{ $i }}][bank]" placeholder="Bank / E-Wallet" value="{{ $acc['bank'] ?? '' }}">
                        <input class="input" name="accounts[{{ $i }}][number]" placeholder="Nomor" value="{{ $acc['number'] ?? '' }}">
                        <input class="input" name="accounts[{{ $i }}][holder]" placeholder="Atas nama" value="{{ $acc['holder'] ?? '' }}">
                    </div>
                @endforeach
            </div>
        @endif

        @if ($webhookUrl && ! in_array($provider, ['manual', 'wallet'], true))
            <div class="field">
                <label>URL Webhook / Callback</label>
                <input class="input" readonly value="{{ $webhookUrl }}" onclick="this.select()">
            </div>
        @endif

        <button class="btn btn-primary" type="submit">Simpan &amp; Tes Koneksi</button>
    </form>

    <aside class="split-side">
        @php($connected = $integration->exists && $integration->last_test_ok)
        @php($disabledChannels = (array) ($integration->settings['disabled_channels'] ?? []))
        <div class="card card-pad">
            <div class="side-row">
                <div>
                    <div class="side-title">{{ ['payment' => 'Payment Gateway', 'distributor' => 'Distributor', 'notification' => 'Notifikasi'][$type] ?? 'Integrasi' }}</div>
                    <span class="badge {{ $connected ? 'badge-success' : ($integration->exists && $integration->last_tested_at ? 'badge-failed' : '') }}" id="conn-badge">
                        {{ $connected ? 'Koneksi berhasil' : ($integration->exists && $integration->last_tested_at ? 'Koneksi gagal' : 'Belum terhubung') }}
                    </span>
                </div>
                <input type="checkbox" class="switch" id="active-switch" aria-label="Aktifkan {{ $label }}"
                       data-url="{{ route('admin.integrations.active', [$type, $provider]) }}" @checked($connected && $integration->is_active) @disabled(! $connected)>
            </div>
            @if ($integration->last_test_message)
                <div class="side-note">{{ $integration->last_test_message }}</div>
            @endif
        </div>

        @if ($channels !== null)
            <div class="card" style="margin-top:14px">
                <div class="card-pad side-row" style="padding-bottom:10px">
                    <div class="side-title">Channel Pembayaran</div>
                    <span class="badge" id="channel-count">{{ count($channels) - count(array_intersect($disabledChannels, array_map(fn ($c) => $c->code, $channels))) }} / {{ count($channels) }} aktif</span>
                </div>
                @forelse (collect($channels)->groupBy('group') as $group => $items)
                    <div class="group-head"><span>{{ ['qris' => 'QRIS', 'va' => 'Virtual Account', 'ewallet' => 'E-Wallet', 'retail' => 'Outlet', 'manual' => 'Transfer', 'wallet' => 'Saldo'][$group] ?? ucfirst($group) }}</span></div>
                    @foreach ($items as $channel)
                        <label class="channel-row">
                            <span>
                                <span class="channel-name">{{ $channel->name }}</span>
                                <span class="channel-fee">
                                    @if ($channel->feeFlat > 0) + {{ rupiah($channel->feeFlat) }} @endif
                                    @if ($channel->feePercent > 0) + {{ rtrim(rtrim(number_format($channel->feePercent, 2, ',', '.'), '0'), ',') }}% @endif
                                    @if ($channel->feeFlat <= 0 && $channel->feePercent <= 0) Tanpa biaya @endif
                                </span>
                            </span>
                            <input type="checkbox" class="switch channel-switch" data-code="{{ $channel->code }}" @checked(! in_array($channel->code, $disabledChannels, true)) aria-label="{{ $channel->name }}">
                        </label>
                    @endforeach
                @empty
                    <div class="empty">Gateway tidak mengembalikan daftar channel.</div>
                @endforelse
            </div>
        @endif
    </aside>
    </div>

    <div class="toast-note" id="toast"></div>
    <script>
    (() => {
        const token = document.querySelector('meta[name=csrf-token]').content;
        const toast = document.getElementById('toast');
        const note = (text, err) => {
            toast.textContent = text;
            toast.className = 'toast-note show' + (err ? ' err' : '');
            clearTimeout(note.t); note.t = setTimeout(() => toast.classList.remove('show'), 1800);
        };
        async function post(url, data) {
            const body = new FormData();
            Object.entries(data).forEach(([k, v]) => body.append(k, v));
            const res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'Gagal menyimpan');
            return json;
        }

        const active = document.getElementById('active-switch');
        active.addEventListener('change', async () => {
            active.disabled = true;
            try {
                const res = await post(active.dataset.url, { active: active.checked ? 1 : 0 });
                active.checked = res.active;
                note(res.active ? 'Diaktifkan' : 'Dinonaktifkan');
            } catch (e) { active.checked = !active.checked; note(e.message, true); }
            active.disabled = false;
        });

        document.querySelectorAll('.channel-switch').forEach(sw => sw.addEventListener('change', async () => {
            sw.disabled = true;
            try {
                const res = await post(@json(route('admin.integrations.channel', $provider)), { code: sw.dataset.code, enabled: sw.checked ? 1 : 0 });
                const count = document.getElementById('channel-count');
                count.textContent = res.active + ' / ' + document.querySelectorAll('.channel-switch').length + ' aktif';
                note('Tersimpan');
            } catch (e) { sw.checked = !sw.checked; note(e.message, true); }
            sw.disabled = false;
        }));
    })();
    </script>

    @if ($logs->isNotEmpty())
        <div class="card" style="margin-top:20px">
            <div class="card-pad"><h3>Riwayat sinkronisasi</h3></div>
            <table data-datatable data-sort-all data-per-page="10">
                <thead><tr><th>Waktu</th><th>Status</th><th class="num">Baru</th><th class="num">Berubah</th><th class="num">Nonaktif</th><th>Catatan</th></tr></thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td data-value="{{ $log->created_at->timestamp }}">{{ $log->created_at->diffForHumans() }}</td>
                        <td><span class="badge badge-{{ $log->status === 'success' ? 'success' : ($log->status === 'failed' ? 'failed' : 'processing') }}">{{ $log->status }}</span></td>
                        <td class="num">{{ $log->created_count }}</td>
                        <td class="num">{{ $log->updated_count }}</td>
                        <td class="num">{{ $log->disabled_count }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($log->error, 80) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
