@php($labels = ['requirements' => 'Server', 'database' => 'Database', 'account' => 'Akun', 'distributor' => 'Distributor', 'payment' => 'Pembayaran', 'finish' => 'Selesai'])
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Instalasi Isiplay</title>
    <link rel="stylesheet" href="{{ asset_version('vendor/editorial-fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset_version('assets/admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset_version('assets/install/install.css') }}">
</head>
<body class="install-page">
<main class="install">
    <header class="install-head">
        <div style="display:flex;align-items:center;gap:10px">@include('partials.isiplay-logo', ['height' => 24]) <span class="beta">Beta</span></div>
        <span class="tag">Instalasi</span>
    </header>
    @php($index = array_search($step, $steps))
    <ol class="stepper" aria-label="Langkah instalasi">
        @foreach ($steps as $i => $name)
            <li @class(['done' => $i < $index, 'now' => $i === $index]) @if ($i === $index) aria-current="step" @endif>
                <span class="dot">@if ($i < $index)✓@else{{ $i + 1 }}@endif</span>
                <span>{{ $labels[$name] }}</span>
            </li>
        @endforeach
    </ol>
    <div class="install-card">
        @if (session('ok'))
            <div class="alert alert-ok">{{ session('ok') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif
        @if (! empty($unreadable))
            <div class="alert alert-warn">
                <b>Kredensial lama perlu diisi ulang.</b>
                Database ini berasal dari toko sebelumnya, dan kredensial {{ implode(', ', $unreadable) }}
                tersimpan dengan APP_KEY toko itu. Instalasi tetap bisa dilanjutkan: isi ulang kredensialnya
                di bawah, atau nanti di admin → Integrasi.
                <details style="margin-top:10px"@if ($errors->has('app_key')) open @endif>
                    <summary>Punya APP_KEY lama? Pulihkan kredensialnya (opsional)</summary>
                    <p style="margin:8px 0 0">Ada di <code>.env</code> atau <code>storage/install.json</code> toko lama.</p>
                    <form method="post" action="{{ route('install.app_key') }}" style="display:flex;gap:8px;margin-top:8px">
                        @csrf
                        <input class="input" name="app_key" placeholder="base64:…" autocomplete="off" style="flex:1">
                        <button class="btn" type="submit">Pulihkan</button>
                    </form>
                </details>
                <form method="post" action="{{ route('install.forget_credentials') }}" style="margin-top:10px">
                    @csrf
                    <button class="btn" type="submit">Hapus kredensial lama &amp; sembunyikan pesan ini</button>
                </form>
            </div>
        @endif
        @yield('content')
    </div>
    <footer class="install-foot">
        <span>Isiplay {{ config('isiplay.version') }} · open source (MIT)</span>
        <span>Langkah {{ $index + 1 }} dari {{ count($steps) }}</span>
    </footer>
</main>
@php($loading = [
    'requirements' => ['Mengecek server'],
    'database' => ['Menghubungkan ke database', 'Membuat tabel', 'Mengisi data awal', 'Menyimpan pengaturan'],
    'account' => ['Membuat akun owner', 'Menyimpan data toko'],
    'distributor' => ['Menghubungkan distributor', 'Mengecek kredensial'],
    'payment' => ['Menghubungkan payment gateway', 'Mengecek kredensial'],
    'finish' => ['Menyelesaikan instalasi', 'Membuka panel admin'],
][$step] ?? ['Memproses'])
<div class="install-loading" data-install-loading data-messages='@json($loading)' role="status" aria-live="polite" hidden>
    <div class="il-stage">
        <span class="il-float f1" aria-hidden="true">100 Diamond</span>
        <span class="il-float f2" aria-hidden="true">Lunas ✓</span>
        <span class="il-float f3" aria-hidden="true">Rp29.000</span>
        <span class="il-float f4" aria-hidden="true">Top-up</span>
        <span class="il-dot d1" aria-hidden="true"></span><span class="il-dot d2" aria-hidden="true"></span><span class="il-dot d3" aria-hidden="true"></span>
        <div class="il-mark" aria-hidden="true"><span class="halo"></span><span class="orbit"></span><span class="plus"></span></div>
        <p class="il-title" data-title></p>
        <p class="il-note">Sebentar ya, jangan tutup halaman ini.</p>
        <ol class="il-steps" data-steps></ol>
        <div class="il-bar" aria-hidden="true"></div>
    </div>
</div>
<script src="{{ asset_version('assets/install/install-loading.js') }}"></script>
</body>
</html>
