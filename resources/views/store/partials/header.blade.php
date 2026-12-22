<div id="stickyNavbar">
    <div class="container">
        <div class="header-navbar">
            <nav class="navbar navbar-expand-lg justify-content-between">
                <div>
                    <a class="burgerMenu hm" onclick="mobileMenu();"><i class="uil uil-bars"></i></a> &nbsp; &nbsp;
                    <a class="navbar-brand" href="{{ route('home') }}">
                        @if (setting('store.logo'))
                            <img src="{{ upload_url(setting('store.logo')) }}" alt="{{ $storeName }}">
                        @else
                            <span class="store-brand-text">{{ $storeName }}</span>
                        @endif
                    </a>
                </div>
                <div class="collapse navbar-collapse nav-style-1" id="navbarText">
                    <ul class="navbar-nav lsl-navbar-nav mb-2 mb-lg-0 ml-4">
                        <li class="list-group-item"><a href="{{ route('home') }}"><i class="uil uil-estate"></i> &nbsp; Home</a></li>
                        <li class="list-group-item"><a href="{{ route('store.track') }}"><i class="uil uil-file-search-alt"></i> &nbsp; Lacak Transaksi</a></li>
                        <li class="list-group-item"><a href="{{ route('store.pricelist') }}"><i class="uil uil-tag-alt"></i> &nbsp; Daftar Harga</a></li>
                    </ul>
                </div>
                <div class="isiplay-navbar hm" style="width: 20%">
                    @include('store.partials.search-game')
                </div>
                @include('store.partials.member-menu')
                <div class="mobileMenuButton">
                    <a onclick="mobileMenu();"><i class="uil uil-bars"></i></a>
                </div>
            </nav>
        </div>
    </div>
</div>
