@php
    $storeName = setting('store.name', config('app.name'));
    $whatsapp = preg_replace('/\D/', '', (string) setting('store.whatsapp'));
    $customer = auth('customer')->user();
    $legacy = 'assets/store/legacy/';
    $themes = app(\App\Support\Themes\ThemeManager::class);
    $activeTheme = $themes->active();
@endphp
<!doctype html>
<html lang="id">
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
<body>
@include('store.partials.toast')

<div id="goTop" class="to-top"><i class="uil uil-angle-up"></i></div>

<div class="container-fluid px-0 header-wrapper">
    <div class="main-header">
        @include('store.partials.header')
        @include('store.partials.mobile-nav')
    </div>
    @yield('hero')
</div>

<div id="app">
    <main>
        @yield('legacy')
    </main>
</div>

<div id="footerView">
    <div class="footerPreviewWrapper">
        <div class="container py-4">
            <div class="row align-items-center">
                <div class="col-md-8 mb-2 mb-md-0 store-footer-links">
                    <a href="{{ route('store.pricelist') }}">Daftar Harga</a>
                    <a href="{{ route('store.track') }}">Lacak Transaksi</a>
                    @if (\App\Models\Post::published()->exists())<a href="{{ route('store.posts.index') }}">Artikel</a>@endif
                    @foreach (\App\Models\Page::published()->where('show_in_footer', true)->orderBy('sort')->orderBy('title')->get(['title', 'slug']) as $footerPage)
                        <a href="{{ route('store.page', $footerPage->slug) }}">{{ $footerPage->title }}</a>
                    @endforeach
                </div>
                <div class="col-md-4 text-md-end" id="copyrightPreview">© {{ date('Y') }} {{ $storeName }}</div>
            </div>
        </div>
    </div>
</div>

@if ($whatsapp)
    <div class="whatsapp">
        <a id="whatsapp" href="https://api.whatsapp.com/send/?phone={{ $whatsapp }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> &nbsp; Support</a>
    </div>
@endif

<script>
    $(window).on('scroll', function () {
        $('#goTop').toggle($(window).scrollTop() > 300);
        $('#stickyNavbar').toggleClass('sticky', window.pageYOffset > 0);
    });
    $('#goTop').on('click', function () { $('html, body').animate({ scrollTop: 0 }, 500); });

    function mobileMenu() {
        var menu = $('.mobile-menu');
        menu.hasClass('showed') ? menu.hide('slide', { direction: 'left' }, 300) : menu.show('slide', { direction: 'left' }, 300);
        menu.toggleClass('showed');
    }

    // Header search: games by name.
    (function () {
        var timer, seq = 0;
        $(document).on('input', '.searchGame', function () {
            var input = $(this), panel = input.closest('.col-12').find('.searchPanel'), term = input.val().trim();
            clearTimeout(timer);
            if (term.length < 2) { panel.hide().empty(); return; }
            timer = setTimeout(function () {
                var mine = ++seq;
                $.getJSON(@json(route('store.search')), { q: term }, function (data) {
                    if (mine !== seq) return;
                    panel.empty();
                    if (!data.games.length) {
                        panel.append($('<div class="searchEmpty">').text('Game tidak ditemukan'));
                    }
                    data.games.forEach(function (g) {
                        panel.append($('<a class="searchItem">').attr('href', g.url)
                            .append($('<img alt="">').attr('src', g.image)).append($('<span>').text(g.name)));
                    });
                    panel.show();
                });
            }, 250);
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('.searchPanel, .searchGame').length) $('.searchPanel').hide();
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
