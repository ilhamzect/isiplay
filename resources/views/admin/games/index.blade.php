@extends('admin.layouts.app')

@section('title', 'Etalase')

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/uil-shim/uil.css') }}">
@endpush

@section('content')
    <div class="page-head">
        <div><h1>Etalase</h1></div>
        <div style="display:flex;gap:8px">
            <a class="btn" href="{{ route('admin.games.changes') }}">Log Perubahan</a>
            <a class="btn" href="{{ route('admin.games.create') }}">Buat Layanan Sendiri</a>
            <a class="btn btn-primary" href="{{ route('admin.games.source') }}">Tambah dari Distributor</a>
        </div>
    </div>

    @include('admin.partials.flash')

    <div class="pills" id="filters">
        <button type="button" class="pill active" data-type="all">Semua</button>
        @foreach ($types as $type => $label)
            <button type="button" class="pill" data-type="{{ $type }}">{{ $label }}</button>
        @endforeach
    </div>
    <input class="input" id="search" type="search" placeholder="Search Game ..." aria-label="Cari game">

    @if ($games->isEmpty())
        <div class="card empty" style="margin-top:16px">Belum ada game. Tarik dari distributor untuk memulai.</div>
    @else
        <div class="etalase" id="games">
            @foreach ($games as $game)
                <div class="card eta-card @if (! $game->is_active) is-hidden @endif" data-type="{{ $game->type }}" data-name="{{ mb_strtolower($game->name) }}">
                    <div class="eta-art" @if ($game->image) style="background-image:url('{{ upload_url($game->image) }}')" @endif>
                        @unless ($game->image){{ mb_strtoupper(mb_substr($game->name, 0, 1)) }}@endunless
                    </div>
                    <div style="min-width:0">
                        <div class="eta-name" title="{{ $game->name }}">{{ $game->name }}</div>
                        <div class="eta-meta">{{ $types[$game->type] ?? $game->type }} · {{ $game->products_count }} item</div>
                        <div class="eta-actions">
                            <button type="button" class="icon-btn @if ($game->is_featured) on @endif" data-toggle="is_featured" data-url="{{ route('admin.games.toggle', $game) }}" title="Favourite" aria-label="Favourite"><i class="uil uil-star"></i></button>
                            <button type="button" class="icon-btn @if (! $game->is_active) off @endif" data-toggle="is_active" data-url="{{ route('admin.games.toggle', $game) }}" title="Tampilkan" aria-label="Tampilkan"><i class="uil {{ $game->is_active ? 'uil-eye' : 'uil-eye-slash' }}"></i></button>
                            <a class="icon-btn" href="{{ route('admin.games.edit', $game) }}" title="Pengaturan" aria-label="Pengaturan"><i class="uil uil-setting"></i></a>
                            <a class="icon-btn primary" href="{{ route('admin.games.pos', $game) }}" title="Jual (POS)" aria-label="Jual (POS)"><i class="uil uil-shopping-bag"></i></a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pager" id="games-pager"></div>
    @endif

    <div class="toast-note" id="toast"></div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const token = document.querySelector('meta[name=csrf-token]').content;
        const cards = [...document.querySelectorAll('.eta-card')];
        const search = document.getElementById('search');
        const toast = document.getElementById('toast');
        let type = 'all';

        const note = (text, err) => {
            toast.textContent = text;
            toast.className = 'toast-note show' + (err ? ' err' : '');
            setTimeout(() => toast.classList.remove('show'), 1800);
        };

        const pager = document.getElementById('games-pager');
        const perPage = 24;

        const apply = (page = 1) => {
            const term = search.value.trim().toLowerCase();
            const match = cards.filter(c => (type === 'all' || c.dataset.type === type) && c.dataset.name.includes(term));
            if (pager) page = buildPager(pager, match.length, perPage, page, apply);
            const visible = new Set(match.slice((page - 1) * perPage, page * perPage));
            cards.forEach(c => c.hidden = !visible.has(c));
        };

        document.querySelectorAll('#filters .pill').forEach(p => p.addEventListener('click', () => {
            document.querySelectorAll('#filters .pill').forEach(x => x.classList.remove('active'));
            p.classList.add('active');
            type = p.dataset.type;
            apply(1);
        }));
        search.addEventListener('input', () => apply(1));
        apply(1);

        document.querySelectorAll('[data-toggle]').forEach(btn => btn.addEventListener('click', async () => {
            const body = new FormData();
            body.append('field', btn.dataset.toggle);
            btn.disabled = true;
            try {
                const res = await fetch(btn.dataset.url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
                if (!res.ok) throw new Error();
                const { value } = await res.json();
                if (btn.dataset.toggle === 'is_featured') {
                    btn.classList.toggle('on', value);
                } else {
                    btn.classList.toggle('off', !value);
                    btn.querySelector('i').className = 'uil ' + (value ? 'uil-eye' : 'uil-eye-slash');
                    btn.closest('.eta-card').classList.toggle('is-hidden', !value);
                }
                note('Tersimpan');
            } catch { note('Gagal menyimpan', true); }
            btn.disabled = false;
        }));
    });
    </script>
@endsection
