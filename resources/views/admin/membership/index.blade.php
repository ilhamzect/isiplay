@extends('admin.layouts.app')

@section('title', 'Membership')

@section('content')
    <div class="page-head"><h1>Membership</h1></div>
    @include('admin.partials.flash')

    @foreach ($levels as $level)
        <form method="post" action="{{ route('admin.membership.update', $level) }}" class="card card-pad" style="margin-bottom:14px">
            @csrf @method('put')
            <div class="row-4">
                <div class="field"><label>Nama level</label><input class="input" name="name" value="{{ $level->name }}" required></div>
                <div class="field"><label>Urutan</label><input class="input" name="rank" type="number" min="0" value="{{ $level->rank }}" required></div>
                <div class="field"><label>Harga upgrade (Rp)</label><input class="input" name="upgrade_price" type="number" min="0" step="1" value="{{ (float) $level->upgrade_price }}"></div>
                <div class="field"><label>Naik otomatis di total belanja (Rp)</label><input class="input" name="min_total_spend" type="number" min="0" step="1" value="{{ $level->min_total_spend !== null ? (float) $level->min_total_spend : '' }}"></div>
            </div>
            <div class="field"><label>Keuntungan (satu per baris)</label><textarea class="input" name="benefits" rows="2">{{ implode("\n", $level->benefits ?? []) }}</textarea></div>
            <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($level->is_active)> Aktif</label>
                <label class="check"><input type="checkbox" name="is_default" value="1" @checked($level->is_default)> Default pendaftar baru</label>
                <span style="color:var(--muted)">{{ $level->customers_count }} pelanggan</span>
                <span style="margin-left:auto;display:flex;gap:8px">
                    <button class="btn btn-primary" type="submit">Simpan</button>
                    @unless ($level->is_default)<button class="btn" type="submit" form="del-{{ $level->id }}">Hapus</button>@endunless
                </span>
            </div>
        </form>
        <form id="del-{{ $level->id }}" method="post" action="{{ route('admin.membership.destroy', $level) }}">@csrf @method('delete')</form>
    @endforeach

    <form method="post" action="{{ route('admin.membership.store') }}" class="card card-pad">
        @csrf
        <h3 style="margin-bottom:12px">Tambah level</h3>
        <div class="row-4">
            <div class="field"><label>Nama level</label><input class="input" name="name" value="{{ old('name') }}" required></div>
            <div class="field"><label>Urutan</label><input class="input" name="rank" type="number" min="0" value="{{ old('rank', ($levels->max('rank') ?? -1) + 1) }}" required></div>
            <div class="field"><label>Harga upgrade (Rp)</label><input class="input" name="upgrade_price" type="number" min="0" step="1" value="{{ old('upgrade_price') }}"></div>
            <div class="field"><label>Naik otomatis di total belanja (Rp)</label><input class="input" name="min_total_spend" type="number" min="0" step="1" value="{{ old('min_total_spend') }}"></div>
        </div>
        <input type="hidden" name="is_active" value="1">
        <button class="btn btn-primary" type="submit">Tambah</button>
    </form>
@endsection
