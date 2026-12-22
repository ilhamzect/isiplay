@extends('admin.layouts.app')

@section('title', 'Pembaruan')

@section('content')
    <div class="page-head">
        <div>
            <h1>Pembaruan</h1>
            <p>Versi terpasang: <strong>Isiplay {{ $version }}</strong>. Unduh zip rilis baru, lalu upload di sini. Toko ini tidak menghubungi server mana pun untuk memeriksa pembaruan.</p>
        </div>
        <a class="btn btn-primary" href="{{ $checkUrl }}" target="_blank" rel="noopener noreferrer">{{ lucide('external-link') }} Cek pembaruan</a>
    </div>

    @include('admin.partials.flash')

    @if ($backup && $backup['state'] === 'copied' && ! $errors->any())
        {{-- Files are in place; finish (migrate) in this new request with the new code. --}}
        <div class="card card-pad">
            <p style="margin:0 0 12px">File Isiplay {{ $backup['to'] }} sudah terpasang. Menyelesaikan pembaruan database…</p>
            <form method="post" action="{{ route('admin.update.finish') }}" id="update-finish">@csrf
                <button class="btn btn-primary" type="submit">Selesaikan pembaruan</button>
            </form>
            <script>document.getElementById('update-finish').submit();</script>
        </div>
    @elseif ($pending)
        <div class="card card-pad">
            <h2 style="margin-top:0">Siap dipasang: Isiplay {{ $pending['version'] }}</h2>
            <table>
                <tr><td class="muted">Dari versi</td><td>{{ $pending['from'] }}</td></tr>
                <tr><td class="muted">Ukuran zip</td><td>{{ number_format($pending['size'] / 1048576, 1, ',', '.') }} MB · {{ number_format($pending['files'], 0, ',', '.') }} file</td></tr>
                @if ($pending['min_php'])<tr><td class="muted">Butuh PHP</td><td>{{ $pending['min_php'] }}+ (server: {{ PHP_VERSION }})</td></tr>@endif
                @if ($pending['removed'])<tr><td class="muted">File lama dihapus</td><td>{{ count($pending['removed']) }}</td></tr>@endif
                <tr><td class="muted">SHA-256</td><td><code style="word-break:break-all">{{ $pending['sha256'] }}</code></td></tr>
            </table>
            <p class="muted">Selama beberapa detik toko masuk mode perawatan. File yang diganti dicadangkan dulu; kalau gagal, semuanya dikembalikan otomatis. Yang tidak disentuh: <code>.env</code>, <code>storage/</code>, <code>public/uploads/</code>, <code>themes/</code>, <code>addons/</code>. Sebaiknya backup database dulu dari panel hosting.</p>
            <form method="post" action="{{ route('admin.update.apply') }}" class="pkg-upload-row">@csrf
                <div class="field">
                    <label for="apply-password">Password kamu</label>
                    <input class="input" id="apply-password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary" type="submit" onclick="this.disabled=true;this.form.submit()">{{ lucide('refresh-cw') }} Pasang pembaruan</button>
            </form>
            <form method="post" action="{{ route('admin.update.cancel') }}" style="margin-top:10px">@csrf
                <button class="btn" type="submit">Buang zip ini</button>
            </form>
        </div>
    @elseif ($uploads)
        <div class="card card-pad" id="update-upload" data-chunk-url="{{ route('admin.update.chunk') }}" data-chunk-size="{{ $chunk }}">
            <h2 style="margin-top:0">{{ lucide('upload') }} Upload zip rilis</h2>
            <p class="muted" style="margin:0 0 12px">Pakai zip pembaruan dari halaman pembaruan Isiplay (namanya berakhiran <code>-update.zip</code>, mis. <code>isiplay-2.1.0-update.zip</code>). Zip dikirim sepotong-sepotong, jadi batas upload hosting tidak masalah. Belum ada yang diganti sampai kamu klik Pasang pembaruan.</p>
            <form method="post" action="{{ route('admin.update.prepare') }}" class="pkg-upload-row">@csrf
                <input type="hidden" name="upload_id">
                <div class="field">
                    <label for="update-file">File .zip</label>
                    <input class="input" id="update-file" type="file" accept=".zip,application/zip" required>
                </div>
                <div class="field">
                    <label for="update-password">Password kamu</label>
                    <input class="input" id="update-password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary" type="submit">Upload</button>
            </form>
            <p class="muted" data-progress hidden style="margin:12px 0 0"></p>
        </div>
        <script>
        (function () {
            const box = document.getElementById('update-upload');
            const form = box.querySelector('form');
            const progress = box.querySelector('[data-progress]');
            const size = Number(box.dataset.chunkSize);
            const token = form.querySelector('[name=_token]').value;

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const file = document.getElementById('update-file').files[0];
                if (!file) return;
                const button = form.querySelector('button');
                button.disabled = true;
                progress.hidden = false;

                const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
                const total = Math.ceil(file.size / size);
                try {
                    for (let i = 0; i < total; i++) {
                        const body = new FormData();
                        body.append('_token', token);
                        body.append('upload_id', id);
                        body.append('index', i);
                        body.append('chunk', file.slice(i * size, (i + 1) * size), 'chunk');
                        const res = await fetch(box.dataset.chunkUrl, {method: 'POST', body, headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                        if (!res.ok) {
                            const data = await res.json().catch(() => ({}));
                            throw new Error(data.message || (res.status === 413
                                ? 'Upload ditolak web server (HTTP 413): batas ukuran upload terlalu kecil. Naikkan client_max_body_size (Nginx) atau LimitRequestBody (Apache), lalu coba lagi.'
                                : 'Upload gagal (HTTP ' + res.status + ').'));
                        }
                        progress.textContent = 'Mengupload… ' + Math.round((i + 1) / total * 100) + '%';
                    }
                } catch (err) {
                    progress.textContent = err.message;
                    button.disabled = false;
                    return;
                }
                progress.textContent = 'Memeriksa zip…';
                form.querySelector('[name=upload_id]').value = id;
                form.submit();
            });
        })();
        </script>
    @else
        <div class="card empty">Upload zip dimatikan di server (<code>ISIPLAY_PACKAGE_UPLOAD=false</code>). Perbarui Isiplay dengan menyalin isi zip rilis lewat file manager hosting (jangan timpa <code>.env</code> dan <code>storage/</code>), lalu jalankan <code>php artisan migrate --force</code>.</div>
    @endif

    @if ($backup && in_array($backup['state'], ['done', 'failed'], true))
        <details class="card card-pad pkg-upload" @if ($backup['state'] === 'failed' || $errors->has('current_password')) open @endif style="margin-top:16px">
            <summary>{{ lucide('history') }} Pembaruan terakhir: {{ $backup['from'] }} → {{ $backup['to'] }}
                @if ($backup['state'] === 'failed')<span class="badge badge-danger">Gagal</span>@endif</summary>
            <p class="muted">{{ \Illuminate\Support\Carbon::parse($backup['at'])->translatedFormat('j M Y H:i') }}.
                Kalau toko bermasalah setelah pembaruan, kembalikan file versi {{ $backup['from'] }}. Perubahan database dari migrasi versi baru tidak ikut dibatalkan.</p>
            <form method="post" action="{{ route('admin.update.rollback') }}" class="pkg-upload-row" onsubmit="return confirm('Kembalikan file Isiplay {{ $backup['from'] }}?')">@csrf
                <div class="field">
                    <label for="rollback-password">Password kamu</label>
                    <input class="input" id="rollback-password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-danger" type="submit">Rollback ke {{ $backup['from'] }}</button>
            </form>
        </details>
    @endif
@endsection
