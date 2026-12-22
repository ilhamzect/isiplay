@extends('store.auth.shell')

@section('title', 'Masuk')
@section('heading', 'Login')

@section('form')
    <form method="post" action="{{ route('store.login') }}">
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label"><i class="uil uil-envelope"></i> Email Address</label>
            <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </div>
        <div class="mb-3">
            <label for="password" class="form-label"><i class="uil uil-lock"></i> Password</label>
            <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <div class="mb-4 mt-2 d-flex justify-content-between align-items-center">
            <button class="btn my-btn-primary" type="submit">Login</button>
            <a href="{{ route('store.password.request') }}" style="font-size:13px">Lupa password?</a>
        </div>
    </form>
    <h6 style="font-weight:200;">Don't have account ?</h6>
    <a href="{{ route('store.register') }}">Register Here</a>
@endsection
