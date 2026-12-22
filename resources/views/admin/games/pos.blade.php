@extends('admin.layouts.app')

@section('title', 'POS · '.$game->name)

@section('content')
    <div class="page-head">
        <div><h1><a class="back" href="{{ route('admin.games.index') }}" aria-label="Kembali">{{ lucide('arrow-left') }}</a> POS · {{ $game->name }}</h1></div>
    </div>

    @include('admin.partials.flash')

    @if ($products->isEmpty())
        <div class="card empty">Tidak ada item yang bisa dijual untuk game ini.</div>
    @else
        <form method="post" action="{{ route('admin.games.sell', $game) }}" id="pos">
            @csrf
            <input type="hidden" name="product_id" id="product_id" value="{{ old('product_id') }}">

            <div class="card card-pad" style="margin-bottom:16px">
                <h3 style="margin-bottom:14px">Item</h3>
                <div class="pos-items">
                    @foreach ($products as $row)
                        <div class="pos-item @if (old('product_id') == $row['product']->id) selected @endif" data-id="{{ $row['product']->id }}" data-price="{{ $row['price'] }}" tabindex="0" role="button">
                            {{ $row['product']->name }}
                            <small>{{ rupiah($row['price']) }}</small>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px">
                <h3 style="margin-bottom:14px">Account Information</h3>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
                    @foreach ($game->input_fields ?? [] as $field)
                        <div class="field">
                            <label for="t-{{ $field['key'] }}">{{ $field['label'] }}</label>
                            @if (($field['type'] ?? 'text') === 'select' && ! empty($field['options']))
                                <select class="input" id="t-{{ $field['key'] }}" name="target[{{ $field['key'] }}]">
                                    @foreach ($field['options'] as $option)
                                        @php($value = is_array($option) ? ($option['value'] ?? '') : $option)
                                        <option value="{{ $value }}" @selected(old('target.'.$field['key']) == $value)>{{ is_array($option) ? ($option['label'] ?? $value) : $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input class="input" id="t-{{ $field['key'] }}" name="target[{{ $field['key'] }}]" value="{{ old('target.'.$field['key']) }}" maxlength="100" autocomplete="off" @required($field['required'] ?? true)>
                            @endif
                        </div>
                    @endforeach
                    <div class="field">
                        <label for="phone">Whatsapp Number</label>
                        <input class="input" id="phone" name="phone" value="{{ old('phone') }}" inputmode="tel" placeholder="08XXXX">
                    </div>
                </div>
            </div>

            <div class="card card-pad" style="max-width:420px">
                <div class="stat-label">Total</div>
                <div class="stat-value" id="total" style="margin-bottom:14px">Rp 0</div>
                <div class="field">
                    <label for="password">Password Admin</label>
                    <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary btn-block" type="submit" id="sell" disabled>Proses Pesanan</button>
            </div>
        </form>

        <script>
        (() => {
            const input = document.getElementById('product_id'), total = document.getElementById('total'), sell = document.getElementById('sell');
            const items = [...document.querySelectorAll('.pos-item')];
            const pick = el => {
                items.forEach(i => i.classList.remove('selected'));
                el.classList.add('selected');
                input.value = el.dataset.id;
                total.textContent = 'Rp ' + Math.round(+el.dataset.price).toLocaleString('id-ID');
                sell.disabled = false;
            };
            items.forEach(el => {
                el.addEventListener('click', () => pick(el));
                el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(el); } });
            });
            const old = items.find(i => i.classList.contains('selected'));
            if (old) pick(old);
            document.getElementById('pos').addEventListener('submit', () => { sell.disabled = true; sell.textContent = 'Memproses ...'; });
        })();
        </script>
    @endif
@endsection
