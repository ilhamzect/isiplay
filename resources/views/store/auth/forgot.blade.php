@extends('store.auth.shell')

@section('title', 'Lupa Password')
@section('heading', 'Lupa Password')

@section('form')
    @if ($available)
        <form method="post" action="{{ route('store.password.request') }}">
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label"><i class="uil uil-envelope"></i> Email Address</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="mb-4 mt-2"><button class="btn my-btn-primary" type="submit">Kirim Tautan Reset</button></div>
        </form>
    @else
        <p>Reset password otomatis belum tersedia di toko ini. Hubungi CS untuk bantuan.</p>
    @endif
    <a href="{{ route('store.login') }}">Login Here</a>
@endsection
