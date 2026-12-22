{{-- Editorial theme layout: same head as Legacy (inner pages keep its CSS), new header, search and footer. --}}
@php
    $storeName = setting('store.name', config('app.name'));
    $whatsapp = preg_replace('/\D/', '', (string) setting('store.whatsapp'));
    $customer = auth('customer')->user();
    $legacy = 'assets/store/legacy/';
    $themes = app(\App\Support\Themes\ThemeManager::class);
    $activeTheme = $themes->active();
    $hasPosts = \App\Models\Post::published()->exists();
@endphp
<!doctype html>
<html lang="id" class="ed">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · @endif{{ $storeName }}</title>
    <meta name="description" content="@yield('description', setting('store.tagline', 'Top up game cepat dan aman.'))">
    @php
        $sliderImage = collect((array) setting('store.sliders', []))->pluck('image')->filter()->first();
        $shareImage = setting('store.logo') ? upload_url(setting('store.logo')) : ($sliderImage ? upload_url($sliderImage) : null);
    @endphp
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $storeName }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="@hasSection('title')@yield('title')@else{{ $storeName }}@endif">
    <meta property="og:description" content="@yield('description', setting('store.tagline', 'Top up game cepat dan aman.'))">
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
    @elseif ($shareImage)
        <meta property="og:image" content="{{ $shareImage }}">
    @endif
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#ffffff">

    <link href="{{ asset('vendor/fontawesome/css/fontawesome.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fontawesome/css/all.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/uil-shim/uil.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/slick/slick.css') }}">
    <link href="{{ asset('vendor/bootstrap/bootstrap.css') }}" rel="stylesheet">
    <link href="{{ asset_version($legacy.'css/base.css') }}" rel="stylesheet">
    @foreach (['theme-frontend', 'theme-component', 'theme-landing', 'theme-responsive', 'isiplay'] as $sheet)
        <link href="{{ asset_version($legacy.'css/'.$sheet.'.css') }}" rel="stylesheet">
    @endforeach
    <link rel="stylesheet" href="{{ route('store.theme_css') }}?v={{ substr(md5(json_encode(setting('theme.colors')).setting('theme.background')), 0, 8) }}">
    <link href="{{ asset_version($legacy.'css/theme-legacy.css') }}" rel="stylesheet">
    <link href="{{ asset_version($legacy.'css/store.css') }}" rel="stylesheet">
    <link href="{{ asset_version('vendor/editorial-fonts/fonts.css') }}" rel="stylesheet">
    @foreach ($activeTheme->styles as $sheet)
        <link href="{{ $themes->asset($sheet) }}" rel="stylesheet">
    @endforeach
    @stack('meta')
    {{ \App\Support\Addons\Hooks::render('store.head') }}

    <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('vendor/slick/slick.min.js') }}"></script>
    <script>
        var assetUrl = @json(asset(''));
        function rupiah(n) { return 'Rp ' + Math.round(+n || 0).toLocaleString('id-ID'); }
    </script>
</head>
<body class="ed-body">
@include('store.partials.toast')

<header class="ed-header">
    <div class="ed-wrap ed-header-row">
        <a class="ed-logo" href="{{ route('home') }}">
            @if (setting('store.logo'))
                <img src="{{ upload_url(setting('store.logo')) }}" alt="{{ $storeName }}">
            @else
                {{ $storeName }}
            @endif
        </a>

        <form class="ed-search" action="{{ route('home') }}" role="search" onsubmit="return false">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            <input class="ed-search-input" type="search" placeholder="Cari game atau voucher" aria-label="Cari game" autocomplete="off">
            <div class="ed-search-panel" hidden></div>
        </form>

        <nav class="ed-nav" aria-label="Menu">
            <a href="{{ route('store.track') }}" @class(['is-active' => request()->routeIs('store.track')])>Cek pesanan</a>
            <a href="{{ route('store.pricelist') }}" @class(['is-active' => request()->routeIs('store.pricelist')])>Daftar harga</a>
            @if ($hasPosts)
                <a href="{{ route('store.posts.index') }}" @class(['is-active' => request()->routeIs('store.posts.*')])>Artikel</a>
            @endif
        </nav>

        <div class="ed-account">
            @if ($customer)
                <a class="ed-pill" href="{{ route('store.account') }}">
                    <span class="ed-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($customer->name, 0, 1)) }}</span>
                    <span class="ed-balance">{{ rupiah($customer->balance) }}</span>
                </a>
            @else
                <a class="ed-pill" href="{{ route('store.register') }}">Daftar</a>
                <a class="ed-pill ed-pill-ink" href="{{ route('store.login') }}">Masuk</a>
            @endif
        </div>
    </div>
</header>

@yield('hero')

<div id="app" class="ed-app">
    <main>
        @yield('legacy')
    </main>
</div>

<footer class="ed-footer">
    <div class="ed-wrap ed-footer-row">
        <div>
            <div class="ed-footer-name">{{ $storeName }}</div>
            @if (setting('store.tagline'))
                <div class="ed-muted">{{ setting('store.tagline') }}</div>
            @endif
        </div>
        <nav class="ed-footer-links" aria-label="Tautan">
            <a href="{{ route('store.pricelist') }}">Daftar harga</a>
            <a href="{{ route('store.track') }}">Cek pesanan</a>
            @if ($hasPosts)<a href="{{ route('store.posts.index') }}">Artikel</a>@endif
            @foreach (\App\Models\Page::published()->where('show_in_footer', true)->orderBy('sort')->orderBy('title')->get(['title', 'slug']) as $footerPage)
                <a href="{{ route('store.page', $footerPage->slug) }}">{{ $footerPage->title }}</a>
            @endforeach
        </nav>
        <div class="ed-muted">© {{ date('Y') }} {{ $storeName }}</div>
    </div>
</footer>

@if ($whatsapp)
    <a class="ed-whatsapp" href="https://api.whatsapp.com/send/?phone={{ $whatsapp }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Bantuan</a>
@endif

<script>
    // Header search: games by name.
    (function () {
        var timer, seq = 0, input = $('.ed-search-input'), panel = $('.ed-search-panel');
        input.on('input', function () {
            var term = input.val().trim();
            clearTimeout(timer);
            if (term.length < 2) { panel.attr('hidden', true).empty(); return; }
            timer = setTimeout(function () {
                var mine = ++seq;
                $.getJSON(@json(route('store.search')), { q: term }, function (data) {
                    if (mine !== seq) return;
                    panel.empty();
                    if (!data.games.length) {
                        panel.append($('<div class="ed-search-empty">').text('Game tidak ditemukan'));
                    }
                    data.games.forEach(function (g) {
                        panel.append($('<a class="ed-search-item">').attr('href', g.url)
                            .append($('<img alt="">').attr('src', g.image)).append($('<span>').text(g.name)));
                    });
                    panel.removeAttr('hidden');
                });
            }, 250);
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('.ed-search').length) panel.attr('hidden', true);
        });
    })();
</script>
@foreach ($activeTheme->scripts as $script)
    <script src="{{ $themes->asset($script) }}"></script>
@endforeach
@stack('scripts')
{{ \App\Support\Addons\Hooks::render('store.body_end') }}
</body>
</html>
