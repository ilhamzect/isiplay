@extends('admin.layouts.app')

@section('title', 'Pengumuman')

@section('content')
    <div class="page-head"><div><h1>Pengumuman</h1></div></div>
    <div class="card card-pad">
        Tambahkan section <strong>Pengumuman</strong> di <a href="{{ route('admin.home.edit') }}">Beranda</a>, isi teks dan link-nya, lalu simpan.
    </div>
@endsection
