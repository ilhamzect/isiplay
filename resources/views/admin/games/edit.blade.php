@extends('admin.layouts.app')

@section('title', $game->name)

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/uil-shim/uil.css') }}">
@endpush

@section('content')
    <div class="page-head">
        <div><h1><a class="back" href="{{ route('admin.games.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> {{ $game->name }}</h1></div>
        <div style="display:flex;gap:8px">
            <a class="btn" href="{{ route('store.game', $game) }}" target="_blank" rel="noopener">View Product</a>
            <a class="btn" href="{{ route('admin.games.pos', $game) }}">Jual (POS)</a>
            <form method="post" action="{{ route('admin.games.destroy', $game) }}" onsubmit="return confirm('Hapus {{ addslashes($game->name) }} beserta {{ $products->count() }} item? Tindakan ini tidak dapat dikembalikan.')">
                @csrf @method('delete')
                <button class="btn btn-danger" type="submit">{{ lucide('trash-2') }} Hapus Game</button>
            </form>
        </div>
    </div>

    @include('admin.partials.flash')

    {{-- General information --}}
    <form method="post" action="{{ route('admin.games.update', $game) }}" enctype="multipart/form-data">
        @csrf @method('put')
        <div class="card card-pad" style="margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
                <h3>General Information</h3>
                <button class="btn btn-primary" type="submit">Save Settings</button>
            </div>

            <label class="upload-box upload-banner" data-preview @if ($game->banner) style="background-image:url('{{ upload_url($game->banner) }}')" @endif>
                <span @if ($game->banner) hidden @endif>Banner</span><input type="file" name="banner" accept="image/*">
            </label>

            <div class="detail-grid">
                <label class="upload-box upload-poster" data-preview @if ($game->image) style="background-image:url('{{ upload_url($game->image) }}')" @endif>
                    <span @if ($game->image) hidden @endif>Poster</span><input type="file" name="image" accept="image/*">
                </label>
                <div>
                    <div class="field"><label for="name">Title</label><input class="input" id="name" name="name" value="{{ old('name', $game->name) }}" required maxlength="150"></div>
                    <div style="display:flex;gap:20px;align-items:end;flex-wrap:wrap">
                        <div class="field" style="width:220px"><label for="type">Tipe</label>
                            <select class="input" id="type" name="type">
                                @foreach ($types as $type => $label)
                                    <option value="{{ $type }}" @selected(old('type', $game->type) === $type)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <label class="field" style="display:flex;gap:10px;align-items:center">
                            <input class="switch" type="checkbox" name="nickname_check" value="1" @checked(old('nickname_check', $game->nickname_check))> Check Username
                        </label>
                    </div>
                    <div class="field"><label for="description">Description</label><textarea class="input" id="description" name="description">{{ old('description', $game->description) }}</textarea></div>
                    <div class="field"><label for="instructions">Payment Instruction</label><textarea class="input" id="instructions" name="instructions">{{ old('instructions', $game->instructions) }}</textarea></div>
                </div>
            </div>
        </div>

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Form</h3>
            @include('admin.games.partials-fields')
        </div>
    </form>

    {{-- Product list --}}
    <div class="card" style="margin-bottom:16px">
        <div class="card-pad" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
                <h3>Product Lists</h3>
                @foreach ($sources as $source)
                    <div class="hint">
                        {{ $source['label'] }} · Sinkron terakhir:
                        @if ($source['last'])
                            {{ $source['last']->format('d M Y H:i') }} ({{ $source['last']->diffForHumans() }})
                        @else
                            belum pernah
                        @endif
                        @unless ($source['active']) · distributor nonaktif @endunless
                    </div>
                    @if ($source['error'])
                        <div class="hint" style="color:var(--danger)">Sinkron otomatis terakhir gagal: {{ \Illuminate\Support\Str::limit($source['error'], 160) }}</div>
                    @endif
                @endforeach
            </div>
            <div style="display:flex;gap:8px">
                @if ($sources->contains('active', true))
                    <button type="button" class="btn" id="sync-btn">{{ lucide('refresh-cw') }} Re-sync</button>
                @endif
                <button type="button" class="btn" id="add-item"><i class="uil uil-plus"></i> Add Item</button>
            </div>
        </div>

        <div class="items-tools">
            <input class="input" id="item-search" type="search" placeholder="Cari item ..." aria-label="Cari item">
            <select class="input" id="item-status" aria-label="Saring item" style="max-width:190px">
                <option value="">Semua item</option>
                <option value="visible">Ditampilkan</option>
                <option value="hidden">Disembunyikan</option>
                <option value="empty">Stok habis</option>
            </select>
        </div>

        <div class="bulk-bar" id="bulk">
            <strong id="bulk-count"></strong>
            <label class="btn" style="position:relative;overflow:hidden">Image<input type="file" id="bulk-image" accept="image/*" style="position:absolute;inset:0;opacity:0;cursor:pointer"></label>
            <button type="button" class="btn" data-bulk="group"><i class="uil uil-archive"></i> Category</button>
            <button type="button" class="btn" data-bulk="ungroup">Remove Category</button>
            <button type="button" class="btn" data-bulk="profit"><i class="uil uil-usd-circle"></i> Change Profit</button>
            <button type="button" class="btn" data-bulk="show">Tampilkan</button>
            <button type="button" class="btn" data-bulk="hide">Sembunyikan</button>
        </div>

        <div class="items-head">
            <input type="checkbox" id="check-all" aria-label="Pilih semua">
            <span>Icon</span><span>SKU</span><span>Label</span><span>Harga Base</span><span>Harga Jual</span><span>Harga Diskon</span><span>Status</span><span>Visible</span><span></span>
        </div>
        <div id="items"></div>
        <div class="empty" id="items-empty" hidden>Belum ada item.</div>
        <div class="pager items-pager" id="items-pager" style="padding:12px"></div>
    </div>

    {{-- Dialogs --}}
    <div class="dialog" id="dlg-group">
        <div class="card card-pad">
            <h3 style="margin-bottom:14px">Add Category</h3>
            <div class="field"><label for="group-name">Label Category</label>
                <input class="input" id="group-name" list="group-list" maxlength="60">
                <datalist id="group-list">@foreach ($groups as $g)<option value="{{ $g }}">@endforeach</datalist>
            </div>
            <div style="display:flex;justify-content:space-between"><button type="button" class="btn" data-close>Batal</button><button type="button" class="btn btn-primary" id="group-apply">Add</button></div>
        </div>
    </div>

    <div class="dialog" id="dlg-profit">
        <div class="card card-pad">
            <h3 style="margin-bottom:14px">Atur Profit</h3>
            <div class="field"><label for="profit-type">Select Type</label>
                <select class="input" id="profit-type"><option value="percent">Percentage (%)</option><option value="flat">Fixed (Rp)</option></select>
            </div>
            <div class="field"><label for="profit-amount">Amount</label><input class="input" id="profit-amount" type="number" min="0" step="any" placeholder="0"></div>
            <div style="display:flex;justify-content:space-between"><button type="button" class="btn" id="profit-remove">Remove Rule</button><button type="button" class="btn btn-primary" id="profit-apply">Apply</button></div>
        </div>
    </div>

    <div class="dialog" id="dlg-item">
        <div class="card card-pad">
            <h3 style="margin-bottom:14px">Add Item</h3>
            <div class="field"><label for="item-name">Label</label><input class="input" id="item-name" maxlength="150"></div>
            <div class="field"><label for="item-cost">Harga Base</label><input class="input" id="item-cost" type="number" min="0" step="any" placeholder="0"></div>
            <div style="display:flex;justify-content:space-between"><button type="button" class="btn" data-close>Batal</button><button type="button" class="btn btn-primary" id="item-apply">Add</button></div>
        </div>
    </div>

    @if ($sources->contains('active', true))
        <div class="dialog" id="sync-dlg">
            <div class="card card-pad" role="dialog" aria-labelledby="sync-title">
                <h3 style="margin-bottom:6px" id="sync-title"></h3>
                <div class="progress-track"><div class="progress-fill" id="sync-fill"></div></div>
                <div style="margin-top:8px;font-size:13px;color:var(--muted)" id="sync-count"></div>
                <p style="margin:12px 0 0;font-size:13px" id="sync-text"></p>
                <div class="alert alert-error" id="sync-error" hidden style="margin:14px 0 0"></div>
                <div id="sync-actions" hidden style="margin-top:14px;text-align:right"><button type="button" class="btn btn-primary" id="sync-close">Tutup</button></div>
            </div>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const el = id => document.getElementById('sync-' + id);
            const token = document.querySelector('meta[name=csrf-token]').content;
            let changed = false;

            async function post(url, data = {}) {
                const body = new FormData();
                Object.entries(data).forEach(([k, v]) => body.append(k, v));
                const res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'Terjadi kesalahan (' + res.status + ').');
                return json;
            }
            function show(done, total) {
                el('fill').style.width = (total ? Math.round(done / total * 100) : 0) + '%';
                el('count').textContent = total ? done + ' / ' + total + ' item' : '';
            }
            function end(title, text, errors) {
                el('title').textContent = title;
                el('text').textContent = text;
                el('error').textContent = errors.join(' ');
                el('error').hidden = errors.length === 0;
                el('actions').hidden = false;
                el('close').focus();
            }

            el('btn').addEventListener('click', async () => {
                el('btn').disabled = true;
                el('error').hidden = el('actions').hidden = true;
                el('title').textContent = 'Mengambil daftar item ...';
                el('text').textContent = 'Jangan tutup atau muat ulang halaman ini.';
                show(0, 0);
                el('dlg').classList.add('show');

                const sum = { created: 0, updated: 0, disabled: 0 };
                try {
                    const { runs, errors } = await post(@json(route('admin.games.sync', $game)));
                    const total = runs.reduce((n, r) => n + r.total, 0);
                    let before = 0;
                    el('title').textContent = 'Menyimpan item ...';
                    show(0, total);
                    for (const run of runs) {
                        for (;;) {
                            const p = await post(@json(route('admin.games.sync.step', $game)), { token: run.token });
                            changed = true;
                            show(before + p.done, total);
                            if (p.finished) { Object.keys(sum).forEach(k => sum[k] += p[k]); break; }
                        }
                        before += run.total;
                    }
                    end(errors.length ? 'Selesai sebagian' : 'Selesai', `${sum.created} item baru, ${sum.updated} harga/stok berubah, ${sum.disabled} tidak tersedia lagi.`, errors);
                } catch (e) { end('Sinkron gagal', '', [e.message]); }
            });
            // Items on the page are the old ones: show the new prices.
            el('close').addEventListener('click', () => {
                if (changed) return location.reload();
                el('dlg').classList.remove('show');
                el('btn').disabled = false;
            });
        });
        </script>
    @endif

    <div class="toast-note" id="toast"></div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const token = document.querySelector('meta[name=csrf-token]').content;
        const urls = {
            product: @json(url('admin/products')),
            create: @json(route('admin.games.products.store', $game)),
            bulk: @json(route('admin.games.products.bulk', $game)),
        };
        let rows = @json($products);

        const wrap = document.getElementById('items');
        const toast = document.getElementById('toast');
        const bulkBar = document.getElementById('bulk');
        const checked = new Set();

        const rp = n => 'Rp ' + Math.round(+n || 0).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const note = (text, err) => {
            toast.textContent = text;
            toast.className = 'toast-note show' + (err ? ' err' : '');
            clearTimeout(note.t); note.t = setTimeout(() => toast.classList.remove('show'), 1800);
        };

        async function send(url, data, method = 'POST') {
            const body = data instanceof FormData ? data : (() => { const f = new FormData(); Object.entries(data || {}).forEach(([k, v]) => Array.isArray(v) ? v.forEach(x => f.append(k + '[]', x)) : f.append(k, v ?? '')); return f; })();
            if (method !== 'POST') body.append('_method', method);
            const res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(json.message || 'Gagal menyimpan');
            return json;
        }

        function rowHtml(r) {
            const custom = r.mode === 'fixed';
            const profit = r.mode === 'percent' || r.mode === 'flat';
            const noteText = profit ? 'Profit +' + (r.mode === 'percent' ? r.mode_value + '%' : rp(r.mode_value)) : '';
            return `
            <div class="item-row" data-id="${r.id}">
                <input type="checkbox" class="pick" ${checked.has(r.id) ? 'checked' : ''} aria-label="Pilih item">
                <label class="upload-box item-icon" ${r.image ? `style="background-image:url('${esc(r.image)}')"` : ''}><input type="file" class="f-image" accept="image/*" aria-label="Icon"></label>
                <div class="sku" title="${esc(r.sku)}">${esc(r.sku)}
                    ${r.distributor ? `<small class="sku-from" title="${esc(r.others.length ? 'Cadangan: ' + r.others.join(', ') : r.distributor)}">${esc(r.distributor)}${r.others.length ? ' +' + r.others.length : ''}</small>` : ''}
                </div>
                <input class="input f-name" value="${esc(r.name)}" maxlength="150" aria-label="Label">
                <input class="input f-cost" type="number" min="0" step="any" value="${r.cost}" ${r.manual ? '' : 'disabled'} aria-label="Harga Base">
                <div>
                    <div class="item-price">
                        <input type="checkbox" class="switch f-custom" ${custom ? 'checked' : ''} ${profit ? 'disabled' : ''} title="Custom Price" aria-label="Custom Price">
                        <input class="input f-price" type="number" min="${r.cost}" step="any" value="${r.regular}" ${custom ? '' : 'disabled'} aria-label="Harga Jual">
                    </div>
                    ${noteText ? `<div class="item-note">${esc(noteText)}</div>` : ''}
                </div>
                <input class="input f-discount" type="number" min="0" step="any" value="${r.discount ?? ''}" placeholder="0" aria-label="Harga Diskon">
                <span class="badge ${r.available ? 'badge-success' : 'badge-failed'}">${r.available ? 'Avail' : 'Empty'}</span>
                <input type="checkbox" class="switch f-visible" ${r.visible ? 'checked' : ''} aria-label="Tampilkan Item">
                ${r.manual ? '<button type="button" class="icon-btn f-delete" aria-label="Hapus item"><i class="uil uil-trash-alt"></i></button>' : '<span></span>'}
            </div>`;
        }

        const perPage = 50;
        let page = 1;

        /** Rows matching the search box and the status filter. */
        function filtered() {
            const term = document.getElementById('item-search').value.trim().toLowerCase();
            const status = document.getElementById('item-status').value;
            return rows.filter(r => (!term || [r.name, r.sku, r.group, r.distributor, ...r.others].join(' ').toLowerCase().includes(term))
                && (status === '' || (status === 'visible' && r.visible) || (status === 'hidden' && !r.visible) || (status === 'empty' && !r.available)));
        }

        function render(target = page) {
            // Grouped items first (by group), then the rest; pages cut through that order.
            const list = filtered().slice().sort((a, b) => (a.group ? 0 : 1) - (b.group ? 0 : 1) || String(a.group || '').localeCompare(String(b.group || '')));
            page = buildPager(document.getElementById('items-pager'), list.length, perPage, target, render);

            let html = '', current = null;
            const hasGroups = rows.some(r => r.group);
            list.slice((page - 1) * perPage, page * perPage).forEach(r => {
                const g = r.group || '';
                if (hasGroups && g !== current) {
                    html += `<div class="group-head"><span>${esc(g || 'Tanpa kategori')}</span></div>`;
                    current = g;
                }
                html += rowHtml(r);
            });
            wrap.innerHTML = html;
            const empty = document.getElementById('items-empty');
            empty.hidden = list.length > 0;
            empty.textContent = rows.length ? 'Tidak ada item yang cocok.' : 'Belum ada item.';
            syncBulk();
        }

        function syncBulk() {
            [...checked].forEach(id => { if (!rows.some(r => r.id === id)) checked.delete(id); });
            bulkBar.classList.toggle('show', checked.size > 0);
            document.getElementById('bulk-count').textContent = checked.size + ' item dipilih';
            const shown = filtered();
            document.getElementById('check-all').checked = shown.length > 0 && shown.every(r => checked.has(r.id));
        }

        const replace = row => { rows = rows.map(r => r.id === row.id ? row : r); render(); };

        async function save(id, data, label) {
            try {
                const { row } = await send(`${urls.product}/${id}`, data);
                replace(row);
                note('Tersimpan' + (label ? ' ' + label : ''));
            } catch (e) { note(e.message, true); render(); }
        }

        wrap.addEventListener('change', e => {
            const el = e.target, rowEl = el.closest('.item-row');
            if (!rowEl) return;
            const id = +rowEl.dataset.id, r = rows.find(x => x.id === id);

            if (el.classList.contains('pick')) { el.checked ? checked.add(id) : checked.delete(id); return syncBulk(); }
            if (el.classList.contains('f-name')) return save(id, { name: el.value.trim() || r.name }, r.sku);
            if (el.classList.contains('f-visible')) return save(id, { is_active: el.checked ? 1 : 0 }, r.sku);
            if (el.classList.contains('f-cost')) return save(id, { cost_price: el.value || 0 }, r.sku);
            if (el.classList.contains('f-discount')) return save(id, { discount_price: el.value }, r.sku);
            if (el.classList.contains('f-custom')) {
                return el.checked
                    ? save(id, { price_mode: 'fixed', price_value: r.regular }, r.sku)
                    : save(id, { price_mode: 'default' }, r.sku);
            }
            if (el.classList.contains('f-price')) {
                const value = Math.max(+el.value || 0, r.cost);
                return save(id, { price_mode: 'fixed', price_value: value }, r.sku);
            }
            if (el.classList.contains('f-image') && el.files[0]) {
                const f = new FormData(); f.append('image', el.files[0]);
                return save(id, f, r.sku);
            }
        });

        wrap.addEventListener('click', async e => {
            const del = e.target.closest('.f-delete');
            if (!del) return;
            const id = +del.closest('.item-row').dataset.id;
            if (!confirm('Hapus item ini? Tindakan ini tidak dapat dikembalikan.')) return;
            try { await send(`${urls.product}/${id}`, {}, 'DELETE'); rows = rows.filter(r => r.id !== id); render(); note('Item dihapus'); }
            catch (err) { note(err.message, true); }
        });

        document.getElementById('check-all').addEventListener('change', e => {
            // "Select all" means everything that matches the current search, on every page.
            const shown = filtered();
            if (e.target.checked) shown.forEach(r => checked.add(r.id)); else shown.forEach(r => checked.delete(r.id));
            render();
        });

        // Dialogs
        const open = id => document.getElementById(id).classList.add('show');
        const closeAll = () => document.querySelectorAll('.dialog').forEach(d => d.classList.remove('show'));
        document.querySelectorAll('.dialog').forEach(d => d.addEventListener('click', e => { if (e.target === d || e.target.closest('[data-close]')) closeAll(); }));

        async function bulk(data) {
            try {
                const body = data instanceof FormData ? data : (() => { const f = new FormData(); Object.entries(data).forEach(([k, v]) => f.append(k, v ?? '')); return f; })();
                [...checked].forEach(id => body.append('ids[]', id));
                await send(urls.bulk, body);
                location.reload();
            } catch (e) { note(e.message, true); }
        }

        bulkBar.addEventListener('click', e => {
            const action = e.target.closest('[data-bulk]')?.dataset.bulk;
            if (action === 'group') open('dlg-group');
            if (action === 'profit') open('dlg-profit');
            if (action === 'ungroup') bulk({ action: 'ungroup' });
            if (action === 'show') bulk({ action: 'visible', visible: 1 });
            if (action === 'hide') bulk({ action: 'visible', visible: 0 });
        });
        document.getElementById('bulk-image').addEventListener('change', e => {
            if (!e.target.files[0]) return;
            const f = new FormData(); f.append('action', 'image'); f.append('image', e.target.files[0]);
            bulk(f);
        });
        document.getElementById('group-apply').addEventListener('click', () => {
            const name = document.getElementById('group-name').value.trim();
            if (name) bulk({ action: 'group', group: name });
        });
        document.getElementById('profit-apply').addEventListener('click', () => bulk({
            action: 'price', price_mode: document.getElementById('profit-type').value, price_value: document.getElementById('profit-amount').value || 0,
        }));
        document.getElementById('profit-remove').addEventListener('click', () => bulk({ action: 'price', price_mode: 'default' }));

        document.getElementById('add-item').addEventListener('click', () => open('dlg-item'));
        document.getElementById('item-apply').addEventListener('click', async () => {
            const name = document.getElementById('item-name').value.trim();
            if (!name) return note('Label wajib diisi', true);
            try {
                const { row } = await send(urls.create, { name, cost_price: document.getElementById('item-cost').value || 0 });
                rows.push(row); render(); closeAll(); note('Item ditambahkan');
                document.getElementById('item-name').value = ''; document.getElementById('item-cost').value = '';
            } catch (e) { note(e.message, true); }
        });

        document.querySelectorAll('[data-preview] input[type=file]').forEach(input => input.addEventListener('change', () => {
            const f = input.files[0];
            if (f) { const box = input.closest('[data-preview]'); box.style.backgroundImage = `url(${URL.createObjectURL(f)})`; box.querySelector('span').hidden = true; }
        }));

        document.getElementById('item-search').addEventListener('input', () => render(1));
        document.getElementById('item-status').addEventListener('change', () => render(1));
        render(1);
    });
    </script>
@endsection
