@extends('install.layout')

@section('content')
    <h1>Toko &amp; akun pemilik</h1>
    <p class="lead">Akun ini dipakai untuk masuk ke panel admin.</p>
    <form method="post" action="{{ route('install.account') }}">
        @csrf
        <div class="field"><label for="store_name">Nama toko</label><input class="input" id="store_name" name="store_name" value="{{ old('store_name') }}" required maxlength="80" autofocus></div>
        <div class="row-2">
            <div class="field"><label for="name">Nama Anda</label><input class="input" id="name" name="name" value="{{ old('name') }}" required autocomplete="name"></div>
            <div class="field"><label for="email">Email</label><input class="input" id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username"></div>
        </div>
        <div class="row-2">
            <div class="field"><label for="password">Password</label><input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
            <div class="field"><label for="password_confirmation">Ulangi password</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary" type="submit">Buat Akun</button>
    </form>
@endsection
