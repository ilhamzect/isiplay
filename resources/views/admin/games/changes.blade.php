@extends('admin.layouts.app')

@section('title', 'Log Perubahan')

@section('content')
    <div class="page-head">
        <div><h1><a class="back" href="{{ route('admin.games.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> Log Perubahan</h1></div>
    </div>

    @forelse ($logs as $log)
        <div class="card" style="margin-bottom:16px">
            <div class="card-pad" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <div><strong>{{ $log->distributor }}</strong> · {{ $log->created_at->format('d M Y H:i') }}</div>
                <div>
                    <span class="badge badge-{{ $log->status === 'failed' ? 'failed' : 'success' }}">{{ $log->status }}</span>
                    <span class="badge">{{ $log->created_count }} baru</span>
                    <span class="badge">{{ $log->updated_count }} berubah</span>
                    <span class="badge">{{ $log->disabled_count }} habis</span>
                </div>
            </div>
            @if ($log->error)
                <div class="card-pad" style="color:var(--danger);padding-top:0">{{ $log->error }}</div>
            @endif
            @php($changes = collect($log->changes ?? [])->filter(fn ($c) => isset($c['cost']) || isset($c['available']))->take(100))
            @if ($changes->isNotEmpty())
                <table data-datatable data-sort-all data-per-page="25">
                    <thead><tr><th>Item</th><th>Perubahan</th><th class="num">Harga lama</th><th class="num">Harga baru</th></tr></thead>
                    <tbody>
                    @foreach ($changes as $c)
                        @php([$old, $new] = array_pad((array) ($c['cost'] ?? []), 2, null))
                        @php([$was, $is] = array_pad((array) ($c['available'] ?? []), 2, null))
                        <tr>
                            <td>{{ $c['name'] ?? $c['sku'] ?? '-' }}</td>
                            <td>
                                @if ($was !== $is)
                                    <span class="badge {{ $is ? 'badge-success' : 'badge-failed' }}">{{ $is ? 'Tersedia lagi' : 'Habis' }}</span>
                                @elseif ($new > $old)
                                    <span class="badge badge-failed">Naik Harga</span>
                                @else
                                    <span class="badge badge-success">Turun Harga</span>
                                @endif
                            </td>
                            <td class="num" data-value="{{ $old ?? '' }}">{{ $old !== null ? rupiah($old) : '-' }}</td>
                            <td class="num" data-value="{{ $new ?? '' }}">{{ $new !== null ? rupiah($new) : '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @empty
        <div class="card empty">Belum ada sinkronisasi.</div>
    @endforelse

    @include('admin.partials.pager', ['paginator' => $logs])
@endsection
