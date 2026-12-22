@extends('admin.layouts.app')

@section('title', $customer->name)

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.customers.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $customer->name }}</h1>
    </div>
    @include('admin.partials.flash')

    <div class="grid-stats">
        <div class="card card-pad"><div class="stat-label">Saldo</div><div class="stat-value">{{ rupiah($customer->balance) }}</div></div>
        <div class="card card-pad"><div class="stat-label">Coin</div><div class="stat-value">{{ number_format($customer->coin, 0, ',', '.') }}</div></div>
        <div class="card card-pad"><div class="stat-label">Total belanja</div><div class="stat-value">{{ rupiah($customer->total_spend) }}</div></div>
    </div>

    <div class="cols">
        <form method="post" action="{{ route('admin.customers.update', $customer) }}" class="card card-pad">
            @csrf @method('put')
            <h3 style="margin-bottom:12px">Akun</h3>
            <dl class="dl" style="margin-bottom:14px">
                <dt>Email</dt><dd>{{ $customer->email ?? '—' }}</dd>
                <dt>No. HP</dt><dd>{{ $customer->phone ?? '—' }}</dd>
                <dt>Terdaftar</dt><dd>{{ $customer->created_at->format('d M Y') }}</dd>
            </dl>
            <div class="field"><label>Level member</label>
                <select class="input" name="membership_level_id"><option value="">—</option>
                    @foreach ($levels as $l)<option value="{{ $l->id }}" @selected($customer->membership_level_id === $l->id)>{{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div class="field"><label>Status</label>
                <select class="input" name="status">
                    <option value="active" @selected($customer->status === 'active')>Aktif</option>
                    <option value="suspended" @selected($customer->status === 'suspended')>Ditangguhkan</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Simpan</button>
        </form>

        <form method="post" action="{{ route('admin.customers.adjust', $customer) }}" class="card card-pad">
            @csrf
            <h3 style="margin-bottom:12px">Sesuaikan saldo</h3>
            <div class="row-2">
                <div class="field"><label>Dompet</label><select class="input" name="wallet"><option value="balance">Saldo</option><option value="coin">Coin</option></select></div>
                <div class="field"><label>Arah</label><select class="input" name="direction"><option value="credit">Tambah</option><option value="debit">Kurangi</option></select></div>
            </div>
            <div class="field"><label>Jumlah</label><input class="input" name="amount" type="number" min="1" step="1" required></div>
            <div class="field"><label>Keterangan</label><input class="input" name="description" maxlength="200" required></div>
            <button class="btn" type="submit">Proses</button>
        </form>
    </div>

    <div class="cols" style="margin-top:20px">
        <div class="card">
            <div class="card-pad"><h3>Mutasi terakhir</h3></div>
            @if ($transactions->isEmpty())<div class="empty">Belum ada mutasi.</div>@else
                <table data-datatable data-sort-all data-per-page="10">
                <thead><tr><th>Waktu</th><th>Keterangan</th><th class="num">Jumlah</th></tr></thead>
                <tbody>
                @foreach ($transactions as $t)
                    <tr>
                        <td data-value="{{ $t->created_at->timestamp }}">{{ $t->created_at->format('d/m H:i') }}</td>
                        <td>{{ $t->wallet === 'coin' ? 'Coin' : 'Saldo' }} · {{ $t->description ?? $t->reason }}</td>
                        <td class="num" data-value="{{ $t->direction === 'credit' ? '' : '-' }}{{ (float) $t->amount }}" style="color:var(--{{ $t->direction === 'credit' ? 'ok' : 'danger' }})">{{ $t->direction === 'credit' ? '+' : '−' }}{{ number_format($t->amount, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                </tbody></table>
            @endif
        </div>
        <div class="card">
            <div class="card-pad"><h3>Pesanan terakhir</h3></div>
            @if ($orders->isEmpty())<div class="empty">Belum ada pesanan.</div>@else
                <table data-datatable data-sort-all data-per-page="10">
                <thead><tr><th>Invoice</th><th>Status</th><th class="num">Total</th></tr></thead>
                <tbody>
                @foreach ($orders as $o)
                    <tr>
                        <td><a href="{{ route('admin.orders.show', $o) }}">{{ $o->invoice }}</a></td>
                        <td><span class="badge badge-{{ $o->status->value }}">{{ $o->status->label() }}</span></td>
                        <td class="num">{{ rupiah($o->total) }}</td>
                    </tr>
                @endforeach
                </tbody></table>
            @endif
        </div>
    </div>
@endsection
