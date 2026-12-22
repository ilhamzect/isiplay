@extends('admin.layouts.app')

@section('title', 'Artikel')

@section('content')
    <div class="page-head">
        <h1>Artikel</h1>
        <a class="btn btn-primary" href="{{ route('admin.posts.create') }}">Tambah Artikel</a>
    </div>
    @include('admin.partials.flash')

    <form class="toolbar" method="get">
        <input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="Judul, kategori">
        <button class="btn" type="submit">Cari</button>
    </form>

    <div class="card">
        @if ($posts->isEmpty())
            <div class="empty">{{ request('q') ? 'Tidak ada artikel yang cocok.' : 'Belum ada artikel.' }}</div>
        @else
            <table>
                <thead><tr>@include('admin.partials.sort-th', ['key' => 'title', 'label' => 'Judul'])@include('admin.partials.sort-th', ['key' => 'category', 'label' => 'Kategori'])@include('admin.partials.sort-th', ['key' => 'published', 'label' => 'Tanggal terbit', 'default' => true])@include('admin.partials.sort-th', ['key' => 'status', 'label' => 'Status'])<th></th></tr></thead>
                <tbody>
                @foreach ($posts as $post)
                    <tr>
                        <td><strong>{{ $post->title }}</strong></td>
                        <td>{{ $post->category ?: '-' }}</td>
                        <td>{{ $post->published_at?->format('d M Y H:i') }}</td>
                        <td>
                            @if (! $post->is_published)<span class="badge">Draf</span>
                            @elseif ($post->published_at?->isFuture())<span class="badge badge-paid">Terjadwal</span>
                            @else<span class="badge badge-success">Terbit</span>@endif
                        </td>
                        <td class="num"><a class="btn" href="{{ route('admin.posts.edit', $post) }}">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @include('admin.partials.pager', ['paginator' => $posts])
@endsection
