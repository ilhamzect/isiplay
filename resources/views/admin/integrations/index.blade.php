@extends('admin.layouts.app')

@section('title', $title)

@section('content')
    <div class="page-head">
        <h1>{{ $title }}</h1>
        @if ($type === 'notification')<a class="btn" href="{{ route('admin.notifications.edit') }}">Template Pesan</a>@endif
    </div>
    @include('admin.partials.flash')

    <div class="card">
        <table data-datatable data-sort-all>
            <thead><tr><th>Provider</th><th>Status</th><th>Tes terakhir</th><th></th></tr></thead>
            <tbody>
            @foreach ($providers as $p)
                <tr>
                    <td><strong>{{ $p['label'] }}</strong></td>
                    <td>
                        @if ($p['integration']?->is_active)
                            <span class="badge badge-success">Aktif</span>
                        @elseif ($p['integration'])
                            <span class="badge">Nonaktif</span>
                        @else
                            <span class="badge">Belum diatur</span>
                        @endif
                    </td>
                    <td data-value="{{ $p['integration']?->last_tested_at?->timestamp ?? 0 }}">
                        @if ($p['integration']?->last_tested_at)
                            <span class="badge {{ $p['integration']->last_test_ok ? 'badge-success' : 'badge-failed' }}">{{ $p['integration']->last_test_ok ? 'OK' : 'Gagal' }}</span>
                            {{ $p['integration']->last_tested_at->diffForHumans() }}
                        @else
                            —
                        @endif
                    </td>
                    <td class="num"><a class="btn" href="{{ route('admin.integrations.edit', [$type, $p['key']]) }}">Atur</a></td>
                </tr>
            @endforeach
            @foreach ($comingSoon as $label)
                <tr>
                    <td><strong>{{ $label }}</strong></td>
                    <td><span class="badge">Segera</span></td>
                    <td data-value="0">—</td>
                    <td></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
