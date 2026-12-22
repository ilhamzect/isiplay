@extends('store.layouts.app')

@section('title', 'Lacak Transaksi')

@section('legacy')
<div class="container mt-4">
    <div id="tracking-form" class="row justify-content-center align-items-center" style="min-height:70vh;">
        <div class="col-md-5 col-12 text-center">
            <div class="mb-4">
                <img src="{{ asset('assets/store/legacy/img/tracking.png') }}" alt="" style="width:100px">
            </div>
            <h6>Lacak Pesananmu</h6>
            <p>Lacak transaksi kamu dengan cara memasukkan Nomor Invoice dibawah ini</p>
            @if ($notFound)
                <div class="alert alert-danger infoUsername" role="alert">Invoice tidak ditemukan. Periksa kembali nomornya.</div>
            @endif
            <form method="get" action="{{ route('store.track') }}" class="row form-group mt-4 justify-content-center g-2">
                <div class="col-7 col-md-6">
                    <input id="invoice" name="invoice" type="text" class="form-control" value="{{ request('invoice') }}" placeholder="{{ setting('order.invoice_prefix', 'IP') }}XXXXXX" required autocomplete="off" autocapitalize="characters" aria-label="Nomor invoice">
                </div>
                <div class="col-3 col-md-2">
                    <button type="submit" class="btn my-btn-primary w-100">Cari</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
