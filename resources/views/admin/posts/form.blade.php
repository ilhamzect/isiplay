@extends('admin.layouts.app')

@section('title', $post->exists ? $post->title : 'Tambah Artikel')

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.posts.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $post->exists ? $post->title : 'Tambah Artikel' }}</h1>
        @if ($post->exists)
            <div style="display:flex;gap:8px">
                @if ($post->is_published && ! $post->published_at?->isFuture())
                    <a class="btn" href="{{ route('store.posts.show', $post->slug) }}" target="_blank" rel="noopener">Lihat</a>
                @endif
                <form method="post" action="{{ route('admin.posts.destroy', $post) }}" onsubmit="return confirm('Hapus artikel ini?')">@csrf @method('delete')<button class="btn" type="submit">Hapus</button></form>
            </div>
        @endif
    </div>
    @include('admin.partials.flash')

    <form method="post" action="{{ $post->exists ? route('admin.posts.update', $post) : route('admin.posts.store') }}" class="card card-pad" enctype="multipart/form-data">
        @csrf
        @if ($post->exists) @method('put') @endif

        <div class="detail-grid">
            <label class="upload-box" data-preview style="aspect-ratio:16/10;@if ($post->image)background-image:url('{{ upload_url($post->image) }}')@endif">
                <span @if ($post->image) hidden @endif>Gambar</span><input type="file" name="image" accept="image/*">
            </label>
            <div>
                <div class="field"><label>Judul</label><input class="input" name="title" value="{{ old('title', $post->title) }}" required maxlength="150"></div>
                <div class="row-2">
                    <div class="field"><label>Alamat (slug)</label><input class="input" name="slug" value="{{ old('slug', $post->slug) }}"></div>
                    <div class="field"><label>Kategori</label><input class="input" name="category" value="{{ old('category', $post->category) }}" maxlength="60"></div>
                </div>
                <div class="field"><label>Ringkasan</label><input class="input" name="excerpt" value="{{ old('excerpt', $post->excerpt) }}" maxlength="300"></div>
            </div>
        </div>
        <div class="field" style="margin-top:14px"><label>Isi (Markdown)</label><textarea class="input" name="body" rows="18" style="font-family:ui-monospace,monospace">{{ old('body', $post->body) }}</textarea></div>
        <div style="display:flex;gap:18px;align-items:end;margin-bottom:14px;flex-wrap:wrap">
            <div class="field" style="margin:0"><label>Tanggal terbit</label><input class="input" name="published_at" type="datetime-local" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}"></div>
            <label class="check"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $post->is_published))> Terbit</label>
        </div>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>

    <script>
        document.querySelector('[data-preview] input').addEventListener('change', e => {
            const f = e.target.files[0];
            if (f) { const box = e.target.closest('[data-preview]'); box.style.backgroundImage = `url(${URL.createObjectURL(f)})`; box.querySelector('span').hidden = true; }
        });
    </script>
@endsection
