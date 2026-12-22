@extends('store.account.shell')

@section('title', 'Transaksi')

@section('member')
    <div class="row"><div class="col-md-6 mt-3"><h5>Transaction History</h5></div></div>
    <div class="card account-card mt-3">
        <div class="card-body responsiveTable">
            @if ($orders->isEmpty())
                <p class="mb-0">Belum ada transaksi.</p>
            @else
                <table class="table table-bordered store-table mb-0">
                    <thead><tr><th>Order ID</th><th>Product</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><a href="{{ route('store.order', $order->invoice) }}">{{ $order->invoice }}</a></td>
                            <td>{{ $order->product_name }}</td>
                            <td class="text-nowrap">{{ rupiah($order->total) }}</td>
                            <td>@include('store.partials.status', ['status' => $order->status])</td>
                            <td class="text-nowrap">{{ $order->created_at->format('d M Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
    @include('store.partials.pager', ['paginator' => $orders])
@endsection
