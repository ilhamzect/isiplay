@extends('install.layout')

@section('content')
    <h1>Selamat datang</h1>
    <p class="lead">Kami cek dulu server Anda sebelum mulai.</p>
    <ul class="check-list">
        @foreach ($checks as $check)
            <li><span>{{ $check['label'] }}</span><span class="{{ $check['ok'] ? 'good' : 'bad' }}">{{ $check['detail'] }}</span></li>
        @endforeach
    </ul>
    @php($locked = collect($checks)->filter(fn ($check) => ! $check['ok'] && isset($check['path']))->pluck('path'))
    @if ($locked->isNotEmpty())
        <div class="install-fix">
            <strong>Folder belum bisa ditulis web server.</strong>
            <p>Di File Manager hosting: klik kanan tiap folder di bawah → Permissions → <code>775</code>, centang "recurse" (terapkan ke isi folder). Atau lewat SSH, di folder Isiplay:</p>
            <code class="block">chmod -R 775 {{ $locked->implode(' ') }}</code>
            <p>Lalu klik Cek Ulang. File <code>.env</code> tidak perlu diubah; pengaturan disimpan di <code>storage/</code>.</p>
        </div>
    @endif
    <form method="post" action="{{ route('install.requirements') }}">
        @csrf
        @if ($met)
            <button class="btn btn-primary" type="submit">Lanjut</button>
        @else
            <a class="btn" href="{{ route('install.step', 'requirements') }}">Cek Ulang</a>
        @endif
    </form>
@endsection
