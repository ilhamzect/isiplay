<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Masuk · {{ setting('store.name', config('app.name')) }} Admin</title>
    <link rel="stylesheet" href="{{ asset_version('assets/admin/admin.css') }}">
</head>
<body>
<main class="auth">
    <div class="card">
        <div style="margin-bottom:18px;display:flex;align-items:center;gap:10px">@include('partials.isiplay-logo', ['height' => 24]) <span class="beta">Beta</span></div>
        <h1>Masuk ke Admin</h1>
        <p>{{ setting('store.name', config('app.name')) }}</p>

        @if (session('install_notice'))<div class="alert alert-ok" style="margin-bottom:14px">{{ session('install_notice') }}</div>@endif
        <form method="post" action="{{ route('admin.login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                @error('email')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input class="input" id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <div class="field">
                <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Masuk</button>
        </form>
    </div>
</main>
</body>
</html>
