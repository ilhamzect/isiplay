@extends('admin.layouts.app')

@section('title', 'Pelanggan')

@section('content')
    <div class="page-head"><h1>Pelanggan</h1></div>
    @include('admin.partials.flash')

    <form class="toolbar" method="get">
        <input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="Nama, email, no. HP">
        <button class="btn" type="submit">Cari</button>
    </form>

    <div class="card">
        @if ($customers->isEmpty())
            <div class="empty">Belum ada pelanggan terdaftar.</div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr>@include('admin.partials.sort-th', ['key' => 'name', 'label' => 'Nama'])<th>Kontak</th><th>Level</th>@include('admin.partials.sort-th', ['key' => 'balance', 'label' => 'Saldo', 'class' => 'num'])@include('admin.partials.sort-th', ['key' => 'spend', 'label' => 'Total belanja', 'class' => 'num'])@include('admin.partials.sort-th', ['key' => 'status', 'label' => 'Status'])</tr></thead>
                    <tbody>
                    @foreach ($customers as $c)
                        <tr>
                            <td><a href="{{ route('admin.customers.show', $c) }}"><strong>{{ $c->name }}</strong></a></td>
                            <td>{{ $c->email }} {{ $c->phone }}</td>
                            <td>{{ $c->membershipLevel?->name ?? '—' }}</td>
                            <td class="num">{{ rupiah($c->balance) }}</td>
                            <td class="num">{{ rupiah($c->total_spend) }}</td>
                            <td><span class="badge {{ $c->status === 'active' ? 'badge-success' : 'badge-failed' }}">{{ $c->status === 'active' ? 'Aktif' : 'Ditangguhkan' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $customers->links('admin.partials.pager') }}
        @endif
    </div>
@endsection
