@extends('install.layout')

@section('content')
    <h1>Hampir selesai</h1>
    <p class="lead">Toko Anda sudah bisa dipakai. Tugas otomatis (cek pembayaran, proses pesanan, perbarui harga) langsung berjalan saat toko dikunjungi.</p>
    <p>Supaya lebih tepat waktu, <strong>disarankan</strong> memasang satu cron job ini di panel hosting (cPanel → Cron Jobs, setiap menit). Bisa juga dipasang nanti; pengingatnya ada di Dashboard admin.</p>
    <code class="block">{{ $cron }}</code>
    <form method="post" action="{{ route('install.finish') }}">
        @csrf
        <button class="btn btn-primary" type="submit">Selesai &amp; Buka Admin</button>
    </form>
@endsection
