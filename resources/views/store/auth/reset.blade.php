@extends('store.auth.shell')

@section('title', 'Password Baru')
@section('heading', 'Password Baru')

@push('meta')<meta name="robots" content="noindex"><meta name="referrer" content="no-referrer">@endpush

@section('form')
    <form method="post" action="{{ route('store.password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label for="email" class="form-label"><i class="uil uil-envelope"></i> Email Address</label>
            <input class="form-control" id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username">
        </div>
        <div class="mb-3">
            <label for="password" class="form-label"><i class="uil uil-lock"></i> New Password</label>
            <input class="form-control" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Confirm Password</label>
            <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        </div>
        <div class="mb-4 mt-2"><button class="btn my-btn-primary" type="submit">Simpan Password</button></div>
    </form>
@endsection
