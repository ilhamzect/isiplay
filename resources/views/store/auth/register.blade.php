@extends('store.auth.shell')

@section('title', 'Daftar')
@section('heading', 'Register')

@section('form')
    <form method="post" action="{{ route('store.register') }}">
        @csrf
        <input type="hidden" name="ref" value="{{ old('ref', request('ref', session('referral_code'))) }}">
        <div class="mb-3">
            <label for="name" class="form-label"><i class="uil uil-user"></i> Name</label>
            <input class="form-control" id="name" name="name" value="{{ old('name') }}" required autofocus autocomplete="name">
        </div>
        <div class="mb-3">
            <label for="phone" class="form-label"><i class="uil uil-whatsapp"></i> Whatsapp Number</label>
            <input class="form-control" id="phone" name="phone" inputmode="tel" value="{{ old('phone') }}" required autocomplete="tel">
        </div>
        <div class="mb-3">
            <label for="email" class="form-label"><i class="uil uil-envelope"></i> Email Address</label>
            <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
        </div>
        <div class="mb-3">
            <label for="password" class="form-label"><i class="uil uil-lock"></i> Password</label>
            <input class="form-control" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Confirm Password</label>
            <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        </div>
        <div class="mb-4 mt-2"><button class="btn my-btn-primary" type="submit">Register</button></div>
    </form>
    <h6 style="font-weight:200;">Already have account ?</h6>
    <a href="{{ route('store.login') }}">Login Here</a>
@endsection
