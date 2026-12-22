@extends('admin.layouts.app')

@section('title', 'Pesanan')

@section('content')
    <div class="page-head"><h1>Pesanan</h1></div>
    @include('admin.partials.flash')

    <form class="toolbar" method="get">
        <input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="Invoice, no. HP, email, produk">
        <select class="input" name="status">
            <option value="">Semua status</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <button class="btn" type="submit">Filter</button>
    </form>

    <div class="card">
        @if ($orders->isEmpty())
            <div class="empty">Tidak ada pesanan.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr>@include('admin.partials.sort-th', ['key' => 'invoice', 'label' => 'Invoice'])@include('admin.partials.sort-th', ['key' => 'product', 'label' => 'Produk'])<th>Tujuan</th>@include('admin.partials.sort-th', ['key' => 'gateway', 'label' => 'Bayar'])@include('admin.partials.sort-th', ['key' => 'status', 'label' => 'Status'])@include('admin.partials.sort-th', ['key' => 'total', 'label' => 'Total', 'class' => 'num'])@include('admin.partials.sort-th', ['key' => 'time', 'label' => 'Waktu', 'default' => true])</tr></thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><a href="{{ route('admin.orders.show', $order) }}"><strong>{{ $order->invoice }}</strong></a></td>
                            <td>{{ $order->product_name }}</td>
                            <td>{{ collect($order->target)->except('nickname')->implode(' / ') }}</td>
                            <td>{{ $order->payment_gateway }}</td>
                            <td><span class="badge badge-{{ $order->status->value }}">{{ $order->status->label() }}</span></td>
                            <td class="num">{{ rupiah($order->total) }}</td>
                            <td>{{ $order->created_at->format('d/m H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $orders->links('admin.partials.pager') }}
        @endif
    </div>
@endsection
