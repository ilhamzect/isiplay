<div class="mobile-menu">
    <div class="row align-items-start brand-mobile">
        <div class="col-10">
            <div class="mobileSearch">@include('store.partials.search-game')</div>
        </div>
        <div class="col-2" style="margin-top:3px;">
            <a onclick="mobileMenu();" class="close-nav-mobile" style="font-size:24px;"><i class="fa-regular fa-circle-xmark"></i></a>
        </div>
    </div>
    <div class="sidebar sidebar-mobile">
        <ul class="list-group list-group-flush">
            @if ($customer)
                <li class="list-gorup-item" style="list-style: none;">
                    <div class="d-flex justify-content-between align-items-center coin-section mt-2 mb-2">
                        <div><img src="{{ asset('assets/store/legacy/img/coin.png') }}" alt="" style="width:20px; margin-top:-5px;"></div>
                        <div><strong style="font-size:12px;" class="coins-amount">{{ number_format((float) $customer->balance, 0, ',', '.') }}</strong></div>
                    </div>
                </li>
            @else
                <li class="list-group-item" style="margin-left:-10px;">
                    <a class="btn my-btn-primary" href="{{ route('store.login') }}"><i class="uil uil-lock"></i> &nbsp; Masuk</a>
                </li>
            @endif
            <li class="list-group-item"><a href="{{ route('home') }}"><i class="uil uil-estate"></i> &nbsp; Home</a></li>
            <li class="list-group-item"><a href="{{ route('store.track') }}"><i class="uil uil-file-search-alt"></i> &nbsp; Lacak Transaksi</a></li>
            <li class="list-group-item"><a href="{{ route('store.pricelist') }}"><i class="uil uil-tag-alt"></i> &nbsp; Daftar Harga</a></li>
            @if ($customer)
                <li class="list-group-item"><a href="{{ route('store.account') }}"><i class="uil uil-apps"></i> &nbsp; Dashboard</a></li>
                <li class="list-group-item"><a href="{{ route('store.transactions') }}"><i class="uil uil-exchange-alt"></i> &nbsp; Transaksi</a></li>
                <li class="list-group-item"><a href="{{ route('store.mutations') }}"><i class="uil uil-invoice"></i> &nbsp; Mutasi</a></li>
                @if (setting('wallet.topup_enabled', true))
                    <li class="list-group-item"><a href="{{ route('store.topup') }}"><i class="uil uil-plus-circle"></i> &nbsp; Top Up Saldo</a></li>
                @endif
                <li class="list-group-item"><a href="{{ route('store.membership') }}"><i class="uil uil-award"></i> &nbsp; Membership</a></li>
                @if (setting('affiliate.enabled', false))
                    <li class="list-group-item"><a href="{{ route('store.affiliate') }}"><i class="uil uil-coins"></i> &nbsp; Afiliasi</a></li>
                @endif
                <li class="list-group-item"><a href="{{ route('store.settings') }}"><i class="uil uil-cog"></i> &nbsp; Pengaturan</a></li>
            @endif
        </ul>
        @if ($customer)
            <hr>
            <ul class="list-group list-group-flush">
                <li class="list-group-item">
                    <form method="post" action="{{ route('store.logout') }}">@csrf
                        <button type="submit" class="store-linklike">Logout</button>
                    </form>
                </li>
            </ul>
        @endif
    </div>
</div>
