@extends('admin.layouts.app')

@section('title', 'Admin & Staf')

@section('content')
    <div class="page-head"><h1>Admin &amp; Staf</h1></div>
    @include('admin.partials.flash')

    @foreach ($users as $user)
        <form method="post" action="{{ route('admin.users.update', $user) }}" class="card card-pad" style="margin-bottom:14px">
            @csrf @method('put')
            <div class="row-4" style="align-items:end">
                <div class="field"><label>Nama</label><input class="input" name="name" value="{{ $user->name }}" required></div>
                <div class="field"><label>Email</label><input class="input" value="{{ $user->email }}" disabled></div>
                <div class="field"><label>Peran</label>
                    <select class="input" name="role">
                        @foreach (['owner' => 'Owner', 'admin' => 'Admin', 'staff' => 'Staf'] as $value => $text)<option value="{{ $value }}" @selected($user->role === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
                <div class="field"><label>Password baru</label><input class="input" name="password" type="password" autocomplete="new-password"></div>
            </div>
            <div style="display:flex;gap:18px;align-items:center">
                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($user->is_active)> Aktif</label>
                <span style="color:var(--muted)">Login terakhir: {{ $user->last_login_at?->diffForHumans() ?? 'belum pernah' }}</span>
                <button class="btn btn-primary" type="submit" style="margin-left:auto">Simpan</button>
            </div>
        </form>
    @endforeach

    <form method="post" action="{{ route('admin.users.store') }}" class="card card-pad">
        @csrf
        <h3 style="margin-bottom:12px">Tambah akun</h3>
        <div class="row-4" style="align-items:end">
            <div class="field"><label>Nama</label><input class="input" name="name" value="{{ old('name') }}" required></div>
            <div class="field"><label>Email</label><input class="input" name="email" type="email" value="{{ old('email') }}" required></div>
            <div class="field"><label>Peran</label>
                <select class="input" name="role"><option value="admin">Admin</option><option value="staff">Staf</option></select>
            </div>
            <div class="field"><label>Password</label><input class="input" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary" type="submit">Tambah</button>
    </form>
@endsection
