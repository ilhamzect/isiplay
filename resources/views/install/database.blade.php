@extends('install.layout')

@section('content')
    <h1>Database</h1>
    <p class="lead">Isiplay memakai MySQL atau MariaDB. Buat database kosong beserta user-nya di panel hosting Anda, lalu isi datanya di sini.</p>
    <form method="post" action="{{ route('install.database') }}" autocomplete="off">
        @csrf
        <div class="row-2">
            <div class="field"><label for="host">Host</label><input class="input" id="host" name="host" required value="{{ old('host', '127.0.0.1') }}"></div>
            <div class="field"><label for="port">Port</label><input class="input" id="port" name="port" required type="number" value="{{ old('port', 3306) }}"></div>
        </div>
        <div class="field"><label for="database">Nama database</label><input class="input" id="database" name="database" required value="{{ old('database') }}"></div>
        <div class="row-2">
            <div class="field"><label for="username">Username</label><input class="input" id="username" name="username" required value="{{ old('username') }}"></div>
            <div class="field"><label for="password">Password</label><input class="input" id="password" name="password" type="password" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary" type="submit">Hubungkan &amp; Buat Tabel</button>
    </form>
@endsection
