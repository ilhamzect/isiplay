@extends('store.account.shell')

@section('title', 'Dashboard')

@section('member')
    <div class="row align-items-center">
        <div class="col-md-7 mb-3"><h5>Dashboard</h5></div>
        <div class="col-md-5 mb-3">
            <div class="coin-container d-flex justify-content-between align-items-center">
                <div>
                    <img src="{{ asset('assets/store/legacy/img/coin.png') }}" alt="" style="width:40px; margin-left:5px; margin-top:-5px;">
                    &nbsp; <strong class="coins-amount">{{ number_format((float) $customer->balance, 0, ',', '.') }}</strong> SALDO
                </div>
                @if (setting('wallet.topup_enabled', true))
                    <div><a href="{{ route('store.topup') }}" class="btn my-btn-primary px-2 py-1" aria-label="Top up saldo"><i class="uil uil-plus"></i></a></div>
                @endif
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card account-card"><div class="card-body">
                <h6 class="mb-2">Total Order</h6>
                <h4 class="mb-0">{{ number_format($totalOrders, 0, ',', '.') }}</h4>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card account-card"><div class="card-body">
                <h6 class="mb-2">Total Pembelian</h6>
                <h4 class="mb-0">{{ rupiah($customer->total_spend) }}</h4>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card account-card"><div class="card-body">
                <h6 class="mb-2">Total Pembelian Bulan Ini</h6>
                <h4 class="mb-0">{{ rupiah($monthlySpend) }}</h4>
            </div></div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card account-card"><div class="card-body">
                <h6 class="mb-2">Coin</h6>
                <h4 class="mb-0">{{ number_format((float) $customer->coin, 0, ',', '.') }}</h4>
            </div></div>
        </div>
        @if (setting('rewards.coin_redeem', true) && (float) $customer->coin >= (int) setting('rewards.coin_redeem_min', 1000))
            <div class="col-md-8 mb-3">
                <div class="card account-card"><div class="card-body">
                    <form method="post" action="{{ route('store.coin.redeem') }}">
                        @csrf
                        <label class="form-label" for="coin">Tukar coin ke saldo</label>
                        <div class="input-group">
                            <input class="form-control" id="coin" name="coin" type="number" inputmode="numeric" min="{{ (int) setting('rewards.coin_redeem_min', 1000) }}" max="{{ (int) $customer->coin }}" value="{{ (int) $customer->coin }}" required>
                            <button class="btn my-btn-primary" type="submit">Tukar</button>
                        </div>
                    </form>
                </div></div>
            </div>
        @endif
    </div>
@endsection
