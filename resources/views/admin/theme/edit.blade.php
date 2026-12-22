@extends('admin.layouts.app')

@section('title', 'Tampilan Toko')

@section('content')
    <div class="page-head">
        <div><h1>Tampilan Toko</h1></div>
        <a class="btn" href="{{ route('home') }}" target="_blank" rel="noopener">Lihat Toko</a>
    </div>

    @include('admin.partials.flash')

    <form method="post" action="{{ route('admin.theme.update') }}" enctype="multipart/form-data">
        @csrf @method('put')

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Slider</h3>
            <div id="slides">
                @foreach ($sliders as $i => $slide)
                    <div class="slide-row">
                        <label class="upload-box slide-img" data-preview style="background-image:url('{{ upload_url($slide['image']) }}')">
                            <span hidden>Gambar</span><input type="file" name="sliders[{{ $i }}][image]" accept="image/*">
                        </label>
                        <input type="hidden" name="sliders[{{ $i }}][keep]" value="{{ $slide['image'] }}">
                        <div class="field" style="margin:0"><label>Link</label><input class="input" name="sliders[{{ $i }}][url]" value="{{ $slide['url'] ?? '' }}" placeholder="https://"></div>
                        <button type="button" class="icon-btn" data-remove aria-label="Hapus slide">×</button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn" id="add-slide">+ Tambah Slide</button>
        </div>

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Background Colors</h3>
            <div class="field">
                <label>Background Image Overlay</label>
                <label class="upload-box upload-banner" data-preview @if ($background) style="background-image:url('{{ upload_url($background) }}')" @endif>
                    <span @if ($background) hidden @endif>Gambar latar</span><input type="file" name="background" accept="image/*">
                </label>
                @if ($background)
                    <label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="background_remove" value="1"> Kembalikan ke gambar bawaan</label>
                @endif
            </div>
            <div class="color-grid">
                @foreach (['background-primary', 'background-secondary'] as $key)
                    @include('admin.theme.color', ['key' => $key])
                @endforeach
            </div>
        </div>

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Global Colors</h3>
            <div class="color-grid">
                @foreach (['primary-color', 'secondary-color', 'primary-color-text'] as $key)
                    @include('admin.theme.color', ['key' => $key])
                @endforeach
            </div>
        </div>

        <div class="card card-pad" style="margin-bottom:16px">
            <h3 style="margin-bottom:14px">Button Colors</h3>
            <div class="color-grid">
                @foreach (['background-button', 'background-button-hover', 'button-color-text'] as $key)
                    @include('admin.theme.color', ['key' => $key])
                @endforeach
            </div>
        </div>

        <button class="btn btn-primary" type="submit">Update</button>
    </form>

    <template id="slide-tpl">
        <div class="slide-row">
            <label class="upload-box slide-img" data-preview><span>Gambar</span><input type="file" name="sliders[__i__][image]" accept="image/*" required></label>
            <div class="field" style="margin:0"><label>Link</label><input class="input" name="sliders[__i__][url]" placeholder="https://"></div>
            <button type="button" class="icon-btn" data-remove aria-label="Hapus slide">×</button>
        </div>
    </template>

    <script>
    (() => {
        const slides = document.getElementById('slides');
        let n = slides.children.length + 100;
        document.getElementById('add-slide').addEventListener('click', () => {
            if (slides.children.length >= 8) return;
            slides.insertAdjacentHTML('beforeend', document.getElementById('slide-tpl').innerHTML.replaceAll('__i__', n++));
        });
        slides.addEventListener('click', e => { if (e.target.closest('[data-remove]')) e.target.closest('.slide-row').remove(); });
        document.addEventListener('change', e => {
            if (e.target.matches('[data-preview] input[type=file]') && e.target.files[0]) {
                const box = e.target.closest('[data-preview]');
                box.style.backgroundImage = `url(${URL.createObjectURL(e.target.files[0])})`;
                box.querySelector('span').hidden = true;
            }
            if (e.target.matches('.color-pick')) e.target.nextElementSibling.value = e.target.value;
            if (e.target.matches('.color-text') && /^#[0-9a-fA-F]{6}$/.test(e.target.value)) e.target.previousElementSibling.value = e.target.value;
        });
    })();
    </script>
@endsection
