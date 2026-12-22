@extends('store.account.shell')

@section('title', 'Mutasi')

@section('member')
    <form method="get" action="{{ route('store.mutations') }}" class="row align-items-center mt-3">
        <div class="col-md-6"><h5>Mutation History</h5></div>
        <div class="col-md-6">
            <div class="d-flex justify-content-md-end align-items-center account-card" style="background:none !important">
                <div><input type="date" class="form-control" name="start_date" value="{{ $start->toDateString() }}" onchange="this.form.submit()" aria-label="Dari tanggal"></div>
                <div>&nbsp; - &nbsp;</div>
                <div><input type="date" class="form-control" name="end_date" value="{{ $end->toDateString() }}" onchange="this.form.submit()" aria-label="Sampai tanggal"></div>
            </div>
        </div>
    </form>
    <div class="card account-card mt-3">
        <div class="card-body responsiveTable">
            @if ($transactions->isEmpty())
                <p class="mb-0">Belum ada mutasi pada rentang tanggal ini.</p>
            @else
                <table class="table table-bordered store-table mb-0">
                    <thead><tr><th>Mutation Date</th><th>Type</th><th>Amount</th><th>Balance</th><th>Description</th></tr></thead>
                    <tbody>
                    @foreach ($transactions as $t)
                        <tr>
                            <td class="text-nowrap">{{ $t->created_at->format('d M Y H:i') }}</td>
                            <td><span class="status-{{ $t->direction === 'credit' ? 'completed' : 'canceled' }}">{{ $t->direction === 'credit' ? 'Masuk' : 'Keluar' }}</span> {{ $t->wallet === 'coin' ? 'Coin' : 'Saldo' }}</td>
                            <td class="text-nowrap">{{ $t->direction === 'credit' ? '+' : '−' }}{{ number_format((float) $t->amount, 0, ',', '.') }}</td>
                            <td class="text-nowrap">{{ number_format((float) $t->balance_after, 0, ',', '.') }}</td>
                            <td>{{ $t->description ?? $t->reason }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
    @include('store.partials.pager', ['paginator' => $transactions])
@endsection
