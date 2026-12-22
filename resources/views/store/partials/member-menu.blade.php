@if ($customer)
    <li class="nav-item dropdown" style="margin-top:-3px; list-style:none !important;">
        <a id="navbarDropdown" class="dropdown-toggle r-menu isiplay-account hm" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            <div class="user-image">
                <img src="{{ asset('assets/store/legacy/img/default.png') }}" alt="">
            </div>
        </a>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
            <li>
                <div class="d-flex justify-content-between align-items-center coin-section mt-2 mb-2">
                    <div><img src="{{ asset('assets/store/legacy/img/coin.png') }}" alt="" style="width:20px; margin-top:-5px;"></div>
                    <div><strong style="font-size:12px;" class="coins-amount">{{ number_format((float) $customer->balance, 0, ',', '.') }}</strong></div>
                </div>
            </li>
            <li><a class="dropdown-item" href="{{ route('store.account') }}">My Profile</a></li>
            <li>
                <form method="post" action="{{ route('store.logout') }}">@csrf
                    <button class="dropdown-item" type="submit">Logout</button>
                </form>
            </li>
        </ul>
    </li>
@else
    <div class="d-flex align-items-center gap-2">
        <a class="r-menu isiplay-account-login btn my-btn-primary hm" href="{{ route('store.register') }}" style="font-size: 12px; border-radius:50px; line-height: 24px; margin-left:10px;">Register</a>
        <a class="r-menu isiplay-account-login btn my-btn-primary hm" href="{{ route('store.login') }}" style="font-size: 12px; border-radius:50px; line-height: 24px;"><i class="uil uil-lock"></i> &nbsp; Login</a>
    </div>
@endif
