@extends('admin.layouts.app')

@section('title', 'Tambah dari Distributor')

@section('content')
    <div class="page-head">
        <div><h1><a class="back" href="{{ route('admin.games.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> Tambah dari Distributor</h1></div>
    </div>

    @include('admin.partials.flash')

    @if ($distributors->isEmpty())
        <div class="card empty">
            Belum ada distributor yang aktif.
            <div style="margin-top:12px"><a class="btn btn-primary" href="{{ route('admin.integrations.index', 'distributor') }}">Hubungkan Distributor</a></div>
        </div>
    @else
        <div class="pills">
            @foreach ($distributors as $key => $label)
                <a class="pill @if ($key === $selected) active @endif" href="{{ route('admin.games.source', ['distributor' => $key]) }}" style="text-decoration:none">{{ $label }}</a>
            @endforeach
        </div>

        @if ($error)
            <div class="alert alert-error">Tidak bisa mengambil daftar game: {{ $error }}</div>
        @elseif ($brands === [])
            <div class="card empty">Distributor ini tidak mengembalikan daftar game.</div>
        @else
            <form method="post" action="{{ route('admin.games.pull') }}" class="card card-pad" id="pull">
                @csrf
                <input type="hidden" name="distributor" value="{{ $selected }}">
                <div class="field">
                    <label for="brand-search">Game</label>
                    <input class="input" id="brand-search" type="search" placeholder="Search Game ..." style="margin-bottom:10px">
                    <div class="brand-list">
                        @foreach ($brands as $brand)
                            <label data-name="{{ mb_strtolower($brand) }}">
                                <input type="checkbox" name="brands[]" value="{{ $brand }}" @checked(in_array($brand, (array) old('brands', []), true))>
                                <span>{{ $brand }}</span>
                                @if (in_array(mb_strtolower($brand), $owned, true))<span class="badge badge-success">Sudah ada</span>@endif
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="field" style="max-width:260px">
                    <label for="type">Tipe</label>
                    <select class="input" id="type" name="type">
                        @foreach ($types as $type => $label)
                            <option value="{{ $type }}" @selected(old('type', 'game') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary" type="submit" id="pull-btn">Tarik Game Terpilih</button>
            </form>

            <div class="dialog" id="progress">
                <div class="card card-pad">
                    <h3 style="margin-bottom:6px" id="progress-title">Mengambil daftar item ...</h3>
                    <div class="progress-track"><div class="progress-fill" id="progress-fill"></div></div>
                    <div style="display:flex;justify-content:space-between;margin-top:8px;font-size:13px;color:var(--muted)">
                        <span id="progress-count">0 / 0</span><span id="progress-percent">0%</span>
                    </div>
                    <p style="margin:12px 0 0;font-size:13px"><i>Jangan tutup atau muat ulang halaman ini.</i></p>
                    <div class="alert alert-error" id="progress-error" hidden style="margin:14px 0 0"></div>
                    <div id="progress-actions" hidden style="margin-top:14px;display:flex;justify-content:space-between">
                        <button type="button" class="btn" id="progress-close">Tutup</button>
                        <button type="button" class="btn btn-primary" id="progress-retry">Lanjutkan</button>
                    </div>
                </div>
            </div>

            <script>
            (() => {
                const token = document.querySelector('meta[name=csrf-token]').content;
                const form = document.getElementById('pull'), btn = document.getElementById('pull-btn');
                const dlg = document.getElementById('progress');
                const el = id => document.getElementById(id);
                let run = null;

                document.getElementById('brand-search').addEventListener('input', e => {
                    const term = e.target.value.trim().toLowerCase();
                    document.querySelectorAll('.brand-list label').forEach(l => l.hidden = !l.dataset.name.includes(term));
                });

                async function post(url, body) {
                    const res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(json.message || 'Terjadi kesalahan (' + res.status + ').');
                    return json;
                }

                function show(done, total) {
                    const pct = total ? Math.round(done / total * 100) : 0;
                    el('progress-fill').style.width = pct + '%';
                    el('progress-count').textContent = done + ' / ' + total;
                    el('progress-percent').textContent = pct + '%';
                }

                function fail(message) {
                    el('progress-error').textContent = message;
                    el('progress-error').hidden = false;
                    el('progress-actions').hidden = false;
                    el('progress-retry').hidden = !run; // nothing to resume when the price list never arrived
                    btn.disabled = false;
                }

                async function steps() {
                    el('progress-error').hidden = true;
                    el('progress-actions').hidden = true;
                    el('progress-title').textContent = 'Menyimpan item ...';
                    try {
                        for (;;) {
                            const body = new FormData();
                            body.append('token', run.token);
                            body.append('type', run.type);
                            const p = await post(@json(route('admin.games.pull.step')), body);
                            show(p.done, p.total);
                            if (p.finished) { el('progress-title').textContent = 'Selesai'; location.href = p.redirect; return; }
                        }
                    } catch (e) { fail(e.message); }
                }

                form.addEventListener('submit', async e => {
                    e.preventDefault();
                    if (!form.querySelector('input[name="brands[]"]:checked')) return alert('Pilih minimal satu game.');
                    btn.disabled = true;
                    run = null;
                    show(0, 0);
                    el('progress-title').textContent = 'Mengambil daftar item ...';
                    el('progress-error').hidden = true;
                    el('progress-actions').hidden = true;
                    dlg.classList.add('show');
                    try {
                        const started = await post(form.action, new FormData(form));
                        run = { token: started.token, type: form.querySelector('[name=type]').value };
                        show(0, started.total);
                        await steps();
                    } catch (err) { fail(err.message); }
                });

                el('progress-retry').addEventListener('click', steps);
                el('progress-close').addEventListener('click', () => dlg.classList.remove('show'));
            })();
            </script>
        @endif
    @endif
@endsection
