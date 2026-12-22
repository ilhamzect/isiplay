<!doctype html>
<html lang="id" data-theme="{{ array_key_exists(setting('admin.theme'), config('isiplay.admin_themes')) ? setting('admin.theme') : 'editorial' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ setting('store.name', config('app.name')) }} Admin</title>
    <link rel="stylesheet" href="{{ asset_version('vendor/editorial-fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset_version('assets/admin/admin.css') }}">
    @stack('head')
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('admin.dashboard') }}" class="brand" aria-label="Isiplay Beta">@include('partials.isiplay-logo', ['height' => 20]) <span class="beta">Beta</span></a>
        <nav class="nav">
            <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>{{ lucide('layout-dashboard') }} Dashboard</a>

            <div class="nav-label">Toko</div>
            <a href="{{ route('admin.orders.index') }}" @class(['active' => request()->routeIs('admin.orders.*')])>{{ lucide('receipt-text') }} Pesanan</a>
            @php($manager = in_array(auth()->user()->role, ['owner', 'admin'], true))
            @if ($manager)
            <a href="{{ route('admin.games.index') }}" @class(['active' => request()->routeIs('admin.games.*')])>{{ lucide('store') }} Etalase</a>
            <a href="{{ route('admin.pricing.index') }}" @class(['active' => request()->routeIs('admin.pricing.*')])>{{ lucide('tags') }} Harga</a>
            @endif
            <a href="{{ route('admin.customers.index') }}" @class(['active' => request()->routeIs('admin.customers.*')])>{{ lucide('users') }} Pelanggan</a>
            @if ($manager)
            <a href="{{ route('admin.membership.index') }}" @class(['active' => request()->routeIs('admin.membership.*')])>{{ lucide('crown') }} Membership</a>

            <div class="nav-label">Tampilan</div>
            <a href="{{ route('admin.theme.edit') }}" @class(['active' => request()->routeIs('admin.theme.*')])>{{ lucide('palette') }} Tampilan Toko</a>
            <a href="{{ route('admin.themes.index') }}" @class(['active' => request()->routeIs('admin.themes.*')])>{{ lucide('paintbrush') }} Tema</a>
            <a href="{{ route('admin.home.edit') }}" @class(['active' => request()->routeIs('admin.home.*')])>{{ lucide('layout-template') }} Beranda</a>
            <a href="{{ route('admin.pages.index') }}" @class(['active' => request()->routeIs('admin.pages.*')])>{{ lucide('file-text') }} Halaman</a>
            <a href="{{ route('admin.posts.index') }}" @class(['active' => request()->routeIs('admin.posts.*')])>{{ lucide('newspaper') }} Artikel</a>

            <div class="nav-label">Sistem</div>
            <a href="{{ route('admin.integrations.index', 'distributor') }}" @class(['active' => request()->is('admin/integrations/distributor*')])>{{ lucide('truck') }} Distributor</a>
            <a href="{{ route('admin.integrations.index', 'payment') }}" @class(['active' => request()->is('admin/integrations/payment*')])>{{ lucide('credit-card') }} Payment Gateway</a>
            <a href="{{ route('admin.integrations.index', 'notification') }}" @class(['active' => request()->is('admin/integrations/notification*') || request()->routeIs('admin.notifications.*')])>{{ lucide('bell') }} Notifikasi</a>
            @if (auth()->user()->role === 'owner')
                <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*')])>{{ lucide('user-cog') }} Admin &amp; Staf</a>
                <a href="{{ route('admin.addons.index') }}" @class(['active' => request()->routeIs('admin.addons.*')])>{{ lucide('puzzle') }} Add-on</a>
                <a href="{{ route('admin.activity.index') }}" @class(['active' => request()->routeIs('admin.activity.*')])>{{ lucide('history') }} Log Aktivitas</a>
                <a href="{{ route('admin.logs.index') }}" @class(['active' => request()->routeIs('admin.logs.*')])>{{ lucide('file-text') }} Log Sistem</a>
                <a href="{{ route('admin.update.index') }}" @class(['active' => request()->routeIs('admin.update.*')])>{{ lucide('refresh-cw') }} Pembaruan</a>
            @endif
            <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>{{ lucide('settings') }} Pengaturan</a>
            @endif

            @php($addonMenu = array_filter(\App\Support\Addons\Hooks::menu(auth()->user()->role), fn ($item) => \Illuminate\Support\Facades\Route::has($item['route'])))
            @if ($addonMenu)
                <div class="nav-label">Add-on</div>
                @foreach ($addonMenu as $item)
                    <a href="{{ route($item['route']) }}" @class(['active' => request()->routeIs($item['route'])])>{{ lucide($item['icon']) }} {{ $item['label'] }}</a>
                @endforeach
            @endif
        </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <a class="btn topbar-store" href="{{ route('home') }}" target="_blank" rel="noopener">{{ lucide('store') }} Lihat Toko</a>
            <form class="topbar-search" method="get" action="{{ route('admin.orders.index') }}" role="search">
                {{ lucide('search') }}
                <input type="search" name="q" placeholder="Cari invoice atau no. HP" aria-label="Cari pesanan" value="{{ request()->routeIs('admin.orders.index') ? request('q') : '' }}">
            </form>
            <form class="topbar-user" method="post" action="{{ route('admin.logout') }}">
                @csrf
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="topbar-name">{{ auth()->user()->name }}</span>
                <button class="icon-btn" type="submit" aria-label="Keluar" title="Keluar">{{ lucide('log-out') }}</button>
            </form>
        </header>
        <main class="content">
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset_version('assets/admin/admin.js') }}"></script>
</body>
</html>
