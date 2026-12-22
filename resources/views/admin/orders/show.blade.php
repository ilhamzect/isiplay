@extends('admin.layouts.app')

@section('title', $order->invoice)

@php
    use App\Domain\Ordering\OrderStatus as S;
    $st = $order->status;
@endphp

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.orders.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $order->invoice }}
            <span class="badge badge-{{ $st->value }}">{{ $st->label() }}</span></h1>
    </div>
    @include('admin.partials.flash')

    <div class="card card-pad" style="margin-bottom:20px">
        <div class="actions">
            @if ($st === S::Pending)
                <form method="post" action="{{ route('admin.orders.action', [$order, 'paid']) }}">@csrf<button class="btn btn-primary">Tandai Lunas</button></form>
                <form method="post" action="{{ route('admin.orders.action', [$order, 'cancel']) }}">@csrf<button class="btn btn-danger">Batalkan</button></form>
            @endif
            @if ($st === S::Paid || $st === S::Failed)
                <form method="post" action="{{ route('admin.orders.action', [$order, 'retry']) }}">@csrf<button class="btn btn-primary">Kirim ke Distributor</button></form>
            @endif
            @if ($st === S::Processing)
                <form method="post" action="{{ route('admin.orders.action', [$order, 'complete']) }}" class="actions">@csrf
                    <input class="input" name="serial_number" placeholder="SN / kode voucher" style="width:220px">
                    <button class="btn btn-primary">Tandai Berhasil</button>
                </form>
                <form method="post" action="{{ route('admin.orders.action', [$order, 'fail']) }}">@csrf<button class="btn btn-danger">Tandai Gagal</button></form>
            @endif
            @if (in_array($st, [S::Paid, S::Failed, S::Success], true))
                @if ($order->customer_id)
                    <form method="post" action="{{ route('admin.orders.action', [$order, 'refund']) }}">@csrf<button class="btn">Refund ke Saldo</button></form>
                @endif
                <form method="post" action="{{ route('admin.orders.action', [$order, 'refunded']) }}">@csrf<button class="btn">Tandai Sudah Direfund</button></form>
            @endif
            @if ($order->canRefetch())
                <form method="post" action="{{ route('admin.orders.action', [$order, 'refetch']) }}">@csrf<button class="btn" title="Tanya status terbaru ke {{ $st === S::Pending ? 'payment gateway' : 'distributor' }}">{{ lucide('refresh-cw') }} Cek Ulang Status</button></form>
            @endif
            @if (isset(\App\Domain\Notification\Notifier::STATUS_EVENTS[$st->value]))
                <form method="post" action="{{ route('admin.orders.action', [$order, 'resend']) }}">@csrf<button class="btn" title="Kirim ulang pesan status ini ke pembeli">{{ lucide('send') }} Kirim Ulang Invoice</button></form>
            @endif
            @if ($st->isFinal() && ! isset(\App\Domain\Notification\Notifier::STATUS_EVENTS[$st->value]))
                <span class="muted">Tidak ada aksi untuk status ini.</span>
            @endif
        </div>
    </div>

    <div class="cols">
        <div class="card card-pad">
            <h3 style="margin-bottom:12px">Pesanan</h3>
            <dl class="dl">
                <dt>Produk</dt><dd>{{ $order->product_name }}</dd>
                @foreach ($order->target as $key => $value)
                    <dt>{{ $key }}</dt><dd>{{ $value }}</dd>
                @endforeach
                <dt>Pelanggan</dt><dd>@if ($order->customer)<a href="{{ route('admin.customers.show', $order->customer) }}">{{ $order->customer->name }}</a>@else Tamu @endif</dd>
                <dt>Kontak</dt><dd>{{ $order->contact_phone }} {{ $order->contact_email }}</dd>
                <dt>Dibuat</dt><dd>{{ $order->created_at->format('d M Y H:i:s') }}</dd>
            </dl>
        </div>
        <div class="card card-pad">
            <h3 style="margin-bottom:12px">Pembayaran &amp; Pengiriman</h3>
            <dl class="dl">
                <dt>Harga</dt><dd>{{ rupiah($order->price) }}</dd>
                <dt>Biaya bayar</dt><dd>{{ rupiah($order->fee) }}</dd>
                <dt>Total</dt><dd><strong>{{ rupiah($order->total) }}</strong></dd>
                <dt>Modal</dt><dd>{{ rupiah($order->cost_price) }} (profit {{ rupiah($order->profit()) }})</dd>
                <dt>Metode</dt><dd>{{ $order->payment_gateway }} · {{ $order->payment_payload['channel_name'] ?? $order->payment_channel }}</dd>
                <dt>Ref. bayar</dt><dd>{{ $order->payment_ref ?? '—' }}</dd>
                <dt>Dibayar</dt><dd>{{ $order->paid_at?->format('d M Y H:i:s') ?? '—' }}</dd>
                <dt>Distributor</dt><dd>{{ $order->distributor ?? '—' }} @if ($order->supplier_sku)({{ $order->supplier_sku }})@endif</dd>
                <dt>Ref. distributor</dt><dd>{{ $order->supplier_ref ?? '—' }}</dd>
                <dt>SN / kode</dt><dd>{{ $order->serial_number ?? '—' }}</dd>
            </dl>
        </div>
    </div>

    <div class="card" style="margin-top:20px">
        <div class="card-pad"><h3>Riwayat</h3></div>
        <table data-datatable data-sort-all>
            <thead><tr><th style="width:150px">Waktu</th><th>Kejadian</th></tr></thead>
            <tbody>
            @foreach ($order->logs as $log)
                <tr>
                    <td style="white-space:nowrap" data-value="{{ $log->created_at->format('U.u') }}">{{ $log->created_at->format('d/m H:i:s') }}</td>
                    <td>
                        @if ($log->to_status)<span class="badge badge-{{ $log->to_status }}">{{ $log->from_status }} → {{ $log->to_status }}</span>@else<span class="badge">{{ $log->event }}</span>@endif
                        {{ $log->message }}
                        @if ($log->payload)<details><summary class="muted">data</summary><pre class="payload">{{ json_encode($log->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
