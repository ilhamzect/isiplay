@extends('admin.layouts.app')

@section('title', 'Template Notifikasi')

@section('content')
    <div class="page-head">
        <h1><a class="back" href="{{ route('admin.integrations.index', 'notification') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> Template Notifikasi</h1>
        <form method="post" action="{{ route('admin.notifications.test') }}">@csrf<button class="btn" type="submit">Kirim Tes ke Admin</button></form>
    </div>
    @include('admin.partials.flash')

    <form method="post" action="{{ route('admin.notifications.update') }}" class="card card-pad form-narrow">
        @csrf @method('put')

        <h3 style="margin-bottom:12px">Kontak admin</h3>
        <div class="row-2">
            <div class="field"><label>WhatsApp admin</label><input class="input" name="admin_whatsapp" value="{{ old('admin_whatsapp', $adminWhatsapp) }}"></div>
            <div class="field"><label>Email admin</label><input class="input" name="admin_email" type="email" value="{{ old('admin_email', $adminEmail) }}"></div>
        </div>

        <h3 style="margin:24px 0 12px">Pesan ke pelanggan</h3>
        @foreach ($templates as $event => $t)
            <div class="field">
                <label class="check"><input type="checkbox" name="templates[{{ $event }}][enabled]" value="1" @checked($t['enabled'])> {{ $t['label'] }}</label>
                <textarea class="input" name="templates[{{ $event }}][body]" rows="5" style="margin-top:6px">{{ old("templates.{$event}.body", $t['body']) }}</textarea>
            </div>
        @endforeach
        <div class="field" style="color:var(--muted)">
            <code>{store}</code> <code>{invoice}</code> <code>{product}</code> <code>{target}</code> <code>{nickname}</code> <code>{total}</code> <code>{status}</code> <code>{payment}</code> <code>{sn}</code> <code>{url}</code>
        </div>

        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
@endsection
