{{-- One homepage section in the editor. $s = section data, $open = start expanded. --}}
@php
    $id = $s['id'];
    $type = $types[$s['type']];
    $name = fn (string $field) => "sections[{$id}][{$field}]";
    $err = fn (string $field) => $errors->first("sections.{$id}.{$field}");
@endphp
<div class="hs-card @if (! $s['enabled']) is-off @endif @if (! empty($open)) is-open @endif" data-section data-type="{{ $s['type'] }}">
    <input type="hidden" name="{{ $name('type') }}" value="{{ $s['type'] }}">

    <div class="hs-head">
        <span class="hs-grip" data-grip title="Geser untuk mengurutkan">{{ lucide('grip-vertical') }}</span>
        <button type="button" class="hs-title" data-toggle>
            {{ lucide($type['icon']) }}
            <strong>{{ $type['label'] }}</strong>
            <span class="muted hs-summary">{{ $s['title'] ?? '' }}</span>
        </button>
        <label class="hs-visible" title="Tampilkan di toko">
            <input type="checkbox" class="switch" name="{{ $name('enabled') }}" value="1" @checked($s['enabled']) data-enabled>
        </label>
        <button type="button" class="icon-btn" data-move="-1" aria-label="Naikkan">{{ lucide('chevron-up') }}</button>
        <button type="button" class="icon-btn" data-move="1" aria-label="Turunkan">{{ lucide('chevron-down') }}</button>
        <button type="button" class="icon-btn btn-danger" data-delete aria-label="Hapus section">{{ lucide('trash-2') }}</button>
    </div>

    <div class="hs-body">
        <p class="muted hs-help">{{ $type['help'] }}</p>

        @if (array_key_exists('title', $s) || array_key_exists('subtitle', $s))
            <div class="row-2">
                @if (array_key_exists('title', $s))
                    <div class="field" style="margin:0">
                        <label>Judul</label>
                        <input class="input" name="{{ $name('title') }}" value="{{ $s['title'] }}" maxlength="120" data-title>
                        @if ($err('title'))<div class="error">{{ $err('title') }}</div>@endif
                    </div>
                @endif
                @if (array_key_exists('subtitle', $s))
                    <div class="field" style="margin:0">
                        <label>Keterangan</label>
                        <input class="input" name="{{ $name('subtitle') }}" value="{{ $s['subtitle'] }}" maxlength="300">
                    </div>
                @endif
            </div>
        @endif

        @if (array_key_exists('game_type', $s) || array_key_exists('limit', $s) || array_key_exists('per_page', $s))
            <div class="row-3">
                @if (array_key_exists('game_type', $s))
                    <div class="field" style="margin:0">
                        <label>Jenis</label>
                        <select class="input" name="{{ $name('game_type') }}">
                            @foreach ($gameTypes as $key => $label)
                                <option value="{{ $key }}" @selected($s['game_type'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if (array_key_exists('limit', $s))
                    <div class="field" style="margin:0">
                        <label>Jumlah ditampilkan</label>
                        <input class="input" type="number" min="1" max="48" name="{{ $name('limit') }}" value="{{ $s['limit'] }}">
                        @if ($err('limit'))<div class="error">{{ $err('limit') }}</div>@endif
                    </div>
                @endif
                @if (array_key_exists('per_page', $s))
                    <div class="field" style="margin:0">
                        <label>Tampil awal (sebelum "Show More")</label>
                        <input class="input" type="number" min="4" max="48" name="{{ $name('per_page') }}" value="{{ $s['per_page'] }}">
                        @if ($err('per_page'))<div class="error">{{ $err('per_page') }}</div>@endif
                    </div>
                @endif
            </div>
        @endif

        @if (array_key_exists('filter', $s))
            <label class="check" style="margin-top:4px"><input type="checkbox" name="{{ $name('filter') }}" value="1" @checked($s['filter'])> Tampilkan tombol filter per jenis</label>
        @endif

        @if (array_key_exists('image', $s))
            <label class="upload-box hs-banner" data-preview @if ($s['image']) style="background-image:url('{{ upload_url($s['image']) }}')" @endif>
                <span @if ($s['image']) hidden @endif>Pilih gambar banner (lebar, mis. 1200×300)</span>
                <input type="file" name="{{ $name('image_file') }}" accept="image/*">
            </label>
            <input type="hidden" name="{{ $name('image') }}" value="{{ $s['image'] }}">
            @if ($err('image_file'))<div class="error" style="margin:-8px 0 10px">{{ $err('image_file') }}</div>@endif
            <div class="row-2">
                <div class="field" style="margin:0">
                    <label>Link (opsional)</label>
                    <input class="input" name="{{ $name('url') }}" value="{{ $s['url'] }}" placeholder="https:// atau /game/…">
                    @if ($err('url'))<div class="error">{{ $err('url') }}</div>@endif
                </div>
                <div class="field" style="margin:0">
                    <label>Teks alternatif</label>
                    <input class="input" name="{{ $name('alt') }}" value="{{ $s['alt'] }}" maxlength="150" placeholder="Deskripsi singkat gambar">
                </div>
            </div>
        @endif

        @if (array_key_exists('body', $s))
            <div class="field" style="margin-top:10px">
                <label>Isi</label>
                <textarea class="input" name="{{ $name('body') }}" rows="6" maxlength="10000">{{ $s['body'] }}</textarea>
                @if ($err('body'))<div class="error">{{ $err('body') }}</div>@endif
            </div>
            <div class="field" style="max-width:220px;margin:0">
                <label>Perataan</label>
                <select class="input" name="{{ $name('align') }}">
                    <option value="left" @selected($s['align'] !== 'center')>Kiri</option>
                    <option value="center" @selected($s['align'] === 'center')>Tengah</option>
                </select>
            </div>
        @endif

        @if (array_key_exists('items', $s))
            <div class="hs-faq" data-faq data-base="{{ $name('items') }}">
                @foreach ($s['items'] as $k => $item)
                    <div class="hs-faq-row">
                        <input class="input" name="{{ $name('items') }}[{{ $k }}][q]" value="{{ $item['q'] }}" placeholder="Pertanyaan" maxlength="200">
                        <textarea class="input" name="{{ $name('items') }}[{{ $k }}][a]" rows="2" placeholder="Jawaban" maxlength="2000">{{ $item['a'] }}</textarea>
                        <button type="button" class="icon-btn" data-faq-remove aria-label="Hapus pertanyaan">×</button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm" data-faq-add>{{ lucide('plus') }} Tambah pertanyaan</button>
        @endif
    </div>
</div>
