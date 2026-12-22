{{-- Member area frame of the legacy theme: profile card + menu on the left, page on the right. --}}
@extends('store.layouts.app')

@push('meta')<meta name="robots" content="noindex">@endpush

@section('legacy')
<div class="container mt-4 mb-5">
    <div class="row">
        <div class="col-md-3">
            <div class="card account-card mb-4" style="border-radius: 1rem; border: none;">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-4 col-3">
                            <img class="member-pic" src="{{ asset('assets/store/legacy/img/default.png') }}" alt="">
                        </div>
                        <div class="col-md-8 col-9" style="min-width:0">
                            <h5 class="mb-0 text-truncate">{{ $customer->name }}</h5>
                            <p class="mb-0 text-truncate" style="font-size: 12px;">{{ $customer->email }}</p>
                            <span class="status-completed" style="font-size:11px">{{ $customer->membershipLevel?->name ?? 'Member' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- On phones the same links live in the slide-out menu, as in the original theme. --}}
            <div class="row mt-4 mb-4 hm">
                <ul class="list-group list-group-member px-2 store-member-menu">
                    @php($menu = array_filter([
                        ['store.account', 'uil-apps', 'Dashboard'],
                        ['store.transactions', 'uil-exchange-alt', 'Transaksi'],
                        ['store.mutations', 'uil-invoice', 'Mutasi'],
                        setting('wallet.topup_enabled', true) ? ['store.topup', 'uil-plus-circle', 'Top Up Saldo'] : null,
                        ['store.membership', 'uil-award', 'Membership'],
                        setting('affiliate.enabled', false) ? ['store.affiliate', 'uil-coins', 'Afiliasi'] : null,
                        ['store.settings', 'uil-cog', 'Pengaturan'],
                    ]))
                    @foreach ($menu as [$route, $icon, $label])
                        <li class="list-group-item @if (request()->routeIs($route)) active @endif"><a href="{{ route($route) }}"><i class="uil {{ $icon }}"></i> &nbsp; {{ $label }}</a></li>
                    @endforeach
                    <li class="list-group-item hm"><hr></li>
                    <li class="list-group-item">
                        <form method="post" action="{{ route('store.logout') }}">@csrf
                            <button type="submit" class="store-linklike"><i class="uil uil-sign-out-alt"></i> &nbsp; Logout</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>

        <div class="col-md-9">
            @if (session('ok'))<div class="alert alert-success infoUsername mb-3" role="alert" style="height:auto">{{ session('ok') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger infoUsername mb-3" role="alert" style="height:auto">{{ $errors->first() }}</div>@endif
            @yield('member')
        </div>
    </div>
</div>
@endsection
