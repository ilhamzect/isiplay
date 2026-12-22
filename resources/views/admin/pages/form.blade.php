@extends('admin.layouts.app')

@section('title', $page->exists ? $page->title : 'Tambah Halaman')

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.pages.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $page->exists ? $page->title : 'Tambah Halaman' }}</h1>
        @if ($page->exists)
            <form method="post" action="{{ route('admin.pages.destroy', $page) }}" onsubmit="return confirm('Hapus halaman ini?')">@csrf @method('delete')<button class="btn" type="submit">Hapus</button></form>
        @endif
    </div>
    @include('admin.partials.flash')

    <form method="post" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="card card-pad">
        @csrf
        @if ($page->exists) @method('put') @endif

        <div class="row-2">
            <div class="field"><label>Judul</label><input class="input" name="title" value="{{ old('title', $page->title) }}" required></div>
            <div class="field"><label>Alamat (slug)</label><input class="input" name="slug" value="{{ old('slug', $page->slug) }}"></div>
        </div>
        <div class="field"><label>Isi (Markdown)</label><textarea class="input" name="body" rows="18" style="font-family:ui-monospace,monospace">{{ old('body', $page->body) }}</textarea></div>
        <div class="row-2">
            <div class="field"><label>Deskripsi untuk mesin pencari</label><input class="input" name="meta_description" maxlength="255" value="{{ old('meta_description', $page->meta_description) }}"></div>
            <div class="field"><label>Urutan</label><input class="input" name="sort" type="number" min="0" value="{{ old('sort', $page->sort ?? 0) }}"></div>
        </div>
        <div style="display:flex;gap:18px;margin-bottom:14px">
            <label class="check"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $page->is_published))> Terbit</label>
            <label class="check"><input type="checkbox" name="show_in_footer" value="1" @checked(old('show_in_footer', $page->show_in_footer))> Tampilkan di footer</label>
        </div>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
@endsection
