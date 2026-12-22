@extends('admin.layouts.app')

@section('title', 'Halaman')

@section('content')
    <div class="page-head">
        <h1>Halaman</h1>
        <a class="btn btn-primary" href="{{ route('admin.pages.create') }}">Tambah Halaman</a>
    </div>
    @include('admin.partials.flash')

    <div class="card">
        @if ($pages->isEmpty())
            <div class="empty">Belum ada halaman. Buat halaman Syarat &amp; Ketentuan, Kebijakan Privasi, atau FAQ.</div>
        @else
            <table data-datatable data-sort-all data-per-page="25">
                <thead><tr><th>Judul</th><th>Alamat</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach ($pages as $page)
                    <tr>
                        <td><strong>{{ $page->title }}</strong></td>
                        <td><a href="{{ route('store.page', $page->slug) }}" target="_blank" rel="noopener">/p/{{ $page->slug }}</a></td>
                        <td><span class="badge {{ $page->is_published ? 'badge-success' : '' }}">{{ $page->is_published ? 'Terbit' : 'Draf' }}</span></td>
                        <td class="num"><a class="btn" href="{{ route('admin.pages.edit', $page) }}">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
