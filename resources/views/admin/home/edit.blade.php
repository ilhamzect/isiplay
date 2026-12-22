@extends('admin.layouts.app')

@section('title', 'Beranda')

@section('content')
    <div class="page-head">
        <div>
            <h1>Beranda</h1>
            <p>Susun isi halaman depan toko: tambah, urutkan, sembunyikan. Slider di bagian atas diatur di <a href="{{ route('admin.theme.edit') }}">Tampilan Toko</a>.</p>
        </div>
        <a class="btn" href="{{ route('home') }}" target="_blank" rel="noopener">Lihat Toko</a>
    </div>

    @include('admin.partials.flash')

    <form method="post" action="{{ route('admin.home.update') }}" enctype="multipart/form-data" id="home-form">
        @csrf @method('put')

        <div id="hs-list" class="hs-list">
            @foreach ($sections as $s)
                @include('admin.home.section', ['s' => $s, 'open' => $errors->has('sections.'.$s['id'].'.*')])
            @endforeach
        </div>
        <p class="muted hs-empty" @if ($sections !== []) hidden @endif>Beranda masih kosong. Tambahkan section di bawah.</p>

        <div class="card card-pad hs-add">
            <h3 style="margin:0 0 10px">Tambah section</h3>
            <div class="hs-add-grid">
                @foreach ($types as $key => $type)
                    <button type="button" class="hs-add-btn" data-add="{{ $key }}" @if ($type['single']) data-single @endif>
                        {{ lucide($type['icon']) }}
                        <span><strong>{{ $type['label'] }}</strong><small>{{ $type['help'] }}</small></span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="actions" style="margin-top:16px">
            <button class="btn btn-primary" type="submit">Simpan Beranda</button>
        </div>
    </form>

    <form method="post" action="{{ route('admin.home.reset') }}" style="margin-top:10px" onsubmit="return confirm('Kembalikan beranda ke susunan bawaan? Section buatan sendiri akan dihapus.')">
        @csrf
        <button class="btn btn-sm" type="submit">Kembalikan ke susunan bawaan</button>
    </form>

    @foreach ($types as $key => $type)
        <template id="hs-tpl-{{ $key }}">
            @include('admin.home.section', ['s' => \App\Support\HomeSections::make($key, '__ID__'), 'open' => true])
        </template>
    @endforeach

    <script>
    (() => {
        const list = document.getElementById('hs-list');
        const empty = document.querySelector('.hs-empty');
        const newId = () => 's' + Array.from(crypto.getRandomValues(new Uint8Array(8)), b => 'abcdefghijklmnopqrstuvwxyz0123456789'[b % 36]).join('');

        const refresh = () => {
            empty.hidden = list.children.length > 0;
            document.querySelectorAll('[data-add][data-single]').forEach(btn => {
                btn.disabled = !!list.querySelector(`[data-section][data-type="${btn.dataset.add}"]`);
            });
        };

        document.querySelectorAll('[data-add]').forEach(btn => btn.addEventListener('click', () => {
            const html = document.getElementById('hs-tpl-' + btn.dataset.add).innerHTML.replaceAll('__ID__', newId());
            list.insertAdjacentHTML('beforeend', html);
            list.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
            refresh();
        }));

        list.addEventListener('click', e => {
            const card = e.target.closest('[data-section]');
            if (!card) return;
            if (e.target.closest('[data-toggle]')) card.classList.toggle('is-open');
            if (e.target.closest('[data-delete]')) { card.remove(); refresh(); }
            const move = e.target.closest('[data-move]');
            if (move) {
                const sibling = move.dataset.move === '-1' ? card.previousElementSibling : card.nextElementSibling;
                if (sibling) move.dataset.move === '-1' ? sibling.before(card) : sibling.after(card);
            }
            if (e.target.closest('[data-faq-add]')) {
                const box = card.querySelector('[data-faq]');
                const k = Date.now();
                box.insertAdjacentHTML('beforeend', `<div class="hs-faq-row">
                    <input class="input" name="${box.dataset.base}[${k}][q]" placeholder="Pertanyaan" maxlength="200">
                    <textarea class="input" name="${box.dataset.base}[${k}][a]" rows="2" placeholder="Jawaban" maxlength="2000"></textarea>
                    <button type="button" class="icon-btn" data-faq-remove aria-label="Hapus pertanyaan">×</button></div>`);
                box.lastElementChild.querySelector('input').focus();
            }
            if (e.target.closest('[data-faq-remove]')) e.target.closest('.hs-faq-row').remove();
        });

        list.addEventListener('change', e => {
            if (e.target.matches('[data-enabled]')) e.target.closest('[data-section]').classList.toggle('is-off', !e.target.checked);
            if (e.target.matches('[data-preview] input[type=file]') && e.target.files[0]) {
                const box = e.target.closest('[data-preview]');
                box.style.backgroundImage = `url(${URL.createObjectURL(e.target.files[0])})`;
                box.querySelector('span').hidden = true;
            }
        });
        list.addEventListener('input', e => {
            if (e.target.matches('[data-title]')) e.target.closest('[data-section]').querySelector('.hs-summary').textContent = e.target.value;
        });

        // Drag by the grip to reorder.
        let dragging = null;
        list.addEventListener('pointerdown', e => {
            const grip = e.target.closest('[data-grip]');
            if (grip) grip.closest('[data-section]').draggable = true;
        });
        list.addEventListener('dragstart', e => {
            dragging = e.target.closest('[data-section]');
            if (!dragging) return;
            dragging.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        list.addEventListener('dragover', e => {
            if (!dragging) return;
            e.preventDefault();
            const over = e.target.closest('[data-section]');
            if (!over || over === dragging) return;
            const box = over.getBoundingClientRect();
            e.clientY > box.top + box.height / 2 ? over.after(dragging) : over.before(dragging);
        });
        list.addEventListener('dragend', () => {
            if (!dragging) return;
            dragging.classList.remove('is-dragging');
            dragging.draggable = false;
            dragging = null;
        });

        refresh();
    })();
    </script>
@endsection
