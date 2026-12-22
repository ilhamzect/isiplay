@extends('admin.layouts.app')

@section('title', 'Add-on')

@section('content')
    <div class="page-head">
        <div>
            <h1>Add-on</h1>
            <p>Tambahan fitur untuk toko. Add-on yang dimatikan tidak dijalankan sama sekali; datanya tetap disimpan.</p>
        </div>
    </div>

    @include('admin.partials.flash')

    @if ($manager->safeMode())
        <div class="alert alert-error">Safe mode aktif (<code>ISIPLAY_SAFE_MODE=true</code> di .env): semua add-on sedang tidak dijalankan.</div>
    @endif

    @if ($addons === [])
        <div class="card empty">
            Belum ada add-on terpasang.
            @if ($uploads) Pasang dari file .zip di bawah, atau salin foldernya ke <code>addons/</code>.@endif
        </div>
    @else
        <div class="card">
            <table data-datatable data-sort-all>
                <thead><tr><th>Add-on</th><th>Versi</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach ($addons as $addon)
                    @php($on = $manager->enabled($addon->slug))
                    <tr>
                        <td>
                            <strong>{{ $addon->name }}</strong>
                            @if ($addon->author)<span class="muted"> · {{ $addon->author }}</span>@endif
                            @if ($addon->description)<div class="muted" style="font-size:13px">{{ $addon->description }}</div>@endif
                            @if ($error = $manager->error($addon->slug))<div class="error">{{ $error }}</div>@endif
                            @unless ($addon->compatible())<div class="error">Butuh Isiplay {{ $addon->requires }} atau lebih baru.</div>@endunless
                        </td>
                        <td>{{ $addon->version }}</td>
                        <td>@if ($on)<span class="badge badge-success">Aktif</span>@else<span class="badge">Mati</span>@endif</td>
                        <td class="pkg-actions" style="justify-content:flex-end">
                            @if ($on)
                                <form method="post" action="{{ route('admin.addons.disable', $addon->slug) }}">@csrf
                                    <button class="btn" type="submit">{{ lucide('power-off') }} Matikan</button></form>
                            @else
                                @if ($addon->compatible())
                                    <form method="post" action="{{ route('admin.addons.enable', $addon->slug) }}">@csrf
                                        <button class="btn btn-primary" type="submit">{{ lucide('power') }} Aktifkan</button></form>
                                @endif
                                <form method="post" action="{{ route('admin.addons.destroy', $addon->slug) }}" onsubmit="return confirm('Hapus add-on {{ addslashes($addon->name) }}? File-nya dihapus dari server; tabel datanya tidak.')">
                                    @csrf @method('delete')<button class="btn btn-danger" type="submit">{{ lucide('trash-2') }} Hapus</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($uploads)
        @include('admin.partials.package-upload', [
            'action' => route('admin.addons.store'),
            'label' => 'Pasang add-on dari file .zip',
            'warning' => 'Add-on menjalankan kode PHP di server dengan akses penuh ke toko. Pasang hanya dari sumber yang kamu percaya. Kalau toko error setelah mengaktifkan add-on, set ISIPLAY_SAFE_MODE=true di .env lalu matikan add-on-nya.',
        ])
    @else
        <p class="muted" style="margin-top:16px">Upload add-on dimatikan di server. Salin folder add-on ke <code>addons/</code> lewat file manager hosting.</p>
    @endif
@endsection
