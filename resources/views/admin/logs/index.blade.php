@extends('admin.layouts.app')

@section('title', 'Log Sistem')

@section('content')
    <div class="page-head">
        <div>
            <h1>Log Sistem</h1>
            <p>Catatan error dan kejadian dari <code>storage/logs</code>, terbaru di atas. Pembayaran yang gagal dibuat tercatat di sini beserta jawaban asli provider. Kredensial disamarkan. Log dijaga otomatis tiap hari: file di atas 5 MB dipangkas ke 1 MB terbaru, log harian lebih dari 14 hari dihapus.</p>
        </div>
        @if ($file)
            <div class="actions">
                <a class="btn" href="{{ route('admin.logs.download', ['file' => $file]) }}">{{ lucide('download') }} Unduh</a>
                <form method="post" action="{{ route('admin.logs.clear') }}" onsubmit="return confirm('Kosongkan {{ $file }}? Isinya tidak bisa dikembalikan.')">
                    @csrf
                    <input type="hidden" name="file" value="{{ $file }}">
                    <button class="btn btn-danger" type="submit">{{ lucide('trash-2') }} Kosongkan</button>
                </form>
                @if (count($files) > 1)
                    <form method="post" action="{{ route('admin.logs.clear') }}" onsubmit="return confirm('Kosongkan semua {{ count($files) }} file log?')">
                        @csrf
                        <input type="hidden" name="all" value="1">
                        <button class="btn btn-danger" type="submit">Kosongkan semua</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    @if (! $file)
        <div class="card card-pad"><p class="muted" style="margin:0">Belum ada file log. Error dan kejadian penting akan muncul di sini.</p></div>
    @else
        <form class="card card-pad log-filter" method="get" action="{{ route('admin.logs.index') }}">
            <select class="input" name="file" onchange="this.form.submit()">
                @foreach ($files as $name => $info)
                    <option value="{{ $name }}" @selected($name === $file)>{{ $name }} · {{ $info['size'] }} · {{ date('j M H:i', $info['modified']) }}</option>
                @endforeach
            </select>
            <select class="input" name="level" onchange="this.form.submit()">
                <option value="">Semua level</option>
                @foreach (\App\Http\Controllers\Admin\LogController::LEVELS as $l)
                    <option value="{{ $l }}" @selected($level === $l)>{{ strtoupper($l) }}</option>
                @endforeach
            </select>
            <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Cari: invoice, gateway, pesan…">
            <button class="btn" type="submit">{{ lucide('search') }} Cari</button>
        </form>

        <p class="muted">{{ number_format($total) }} entri{{ $level || $q !== '' ? ' cocok' : '' }}@if ($truncated) · file besar: hanya 2 MB terakhir yang ditampilkan, unduh untuk isi lengkap @endif.</p>

        @forelse ($entries as $e)
            <details class="card log-entry log-{{ $e['level'] }}">
                <summary>
                    <span class="log-level">{{ strtoupper($e['level']) }}</span>
                    <span class="log-time">{{ $e['time'] }}</span>
                    <span class="log-msg">{{ $e['message'] }}</span>
                </summary>
                <pre>{{ $e['detail'] }}</pre>
            </details>
        @empty
            <div class="card card-pad"><p class="muted" style="margin:0">Tidak ada entri.</p></div>
        @endforelse

        @if ($pages > 1)
            <div class="log-pager">
                @if ($page > 1)<a class="btn" href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}">← Lebih baru</a>@endif
                <span class="muted">Halaman {{ $page }} / {{ $pages }}</span>
                @if ($page < $pages)<a class="btn" href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}">Lebih lama →</a>@endif
            </div>
        @endif
    @endif
@endsection
