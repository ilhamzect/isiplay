@extends('admin.layouts.app')

@section('title', 'Log Aktivitas')

@section('content')
    <div class="page-head">
        <div>
            <h1>Log Aktivitas</h1>
            <p class="muted">Setiap perubahan dan login di panel admin: siapa, apa, kapan, dari IP mana. Password dan kunci API tidak pernah dicatat. Disimpan {{ $keepDays }} hari.</p>
        </div>
    </div>

    <form method="get" class="card card-pad" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,260px));gap:12px;margin-bottom:16px">
        <label>Admin
            <select class="input" name="user" onchange="this.form.submit()">
                <option value="">Semua</option>
                @foreach ($users as $u)
                    <option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Jenis
            <select class="input" name="type" onchange="this.form.submit()">
                <option value="">Semua aktivitas</option>
                <option value="login" @selected(request('type') === 'login')>Login &amp; logout</option>
            </select>
        </label>
        <noscript><button class="btn" type="submit">Terapkan</button></noscript>
    </form>

    <div class="card">
        @if ($activities->isEmpty())
            <div class="empty">Belum ada aktivitas.</div>
        @else
            <table>
                <thead><tr>@include('admin.partials.sort-th', ['key' => 'time', 'label' => 'Waktu', 'default' => true])<th>Admin</th>@include('admin.partials.sort-th', ['key' => 'action', 'label' => 'Aktivitas'])@include('admin.partials.sort-th', ['key' => 'ip', 'label' => 'IP'])<th>Detail</th></tr></thead>
                <tbody>
                @foreach ($activities as $a)
                    <tr>
                        <td style="white-space:nowrap">{{ $a->created_at?->format('d M Y H:i:s') }}</td>
                        <td>{{ $a->user?->name ?? ($a->details['email'] ?? '-') }}</td>
                        <td>
                            @if ($a->action === 'login')
                                <span class="badge badge-success">Login</span>
                            @elseif ($a->action === 'login_failed')
                                <span class="badge badge-failed">Login gagal</span>
                            @else
                                <code>{{ $a->action }}</code>
                                @if ($a->status && $a->status >= 400)
                                    <span class="badge badge-failed">{{ $a->status }}</span>
                                @endif
                                <div class="muted" style="font-size:12px">{{ $a->method }} {{ $a->path }}</div>
                            @endif
                        </td>
                        <td>{{ $a->ip }}</td>
                        <td>
                            @if ($a->details)
                                <details><summary>Lihat</summary>
                                    <pre style="white-space:pre-wrap;max-width:520px;font-size:12px;margin:8px 0 0">{{ json_encode($a->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @include('admin.partials.pager', ['paginator' => $activities])
@endsection
