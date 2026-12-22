@extends('install.layout')

@section('content')
    <h1>{{ $type === 'distributor' ? 'Distributor' : 'Payment gateway' }}</h1>
    <p class="lead">
        {{ $type === 'distributor'
            ? 'Hubungkan akun distributor Anda untuk mengisi katalog dan memproses pesanan otomatis.'
            : 'Hubungkan payment gateway untuk menerima pembayaran otomatis.' }}
        Bisa diatur nanti dari panel admin.
    </p>
    <form method="post" action="{{ route('install.provider', $type) }}" autocomplete="off">
        @csrf
        <div class="field">
            <label for="provider">Provider</label>
            <select class="input" id="provider" name="provider">
                @foreach ($providers as $key => $p)
                    <option value="{{ $key }}" @selected(old('provider') === $key)>{{ $p['label'] }}</option>
                @endforeach
                @foreach ($comingSoon as $label)
                    <option disabled>{{ $label }} (Segera)</option>
                @endforeach
            </select>
        </div>
        @foreach ($providers as $key => $p)
            <fieldset data-provider="{{ $key }}" style="border:0;padding:0;margin:0" hidden>
                @foreach ($p['fields'] as $field)
                    <div class="field">
                        <label for="f-{{ $key }}-{{ $field->key }}">{{ $field->label }}</label>
                        @if ($field->type === 'select')
                            <select class="input" id="f-{{ $key }}-{{ $field->key }}" name="credentials[{{ $key }}][{{ $field->key }}]">
                                @foreach ($field->options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                            </select>
                        @elseif ($field->type === 'secret_text')
                            <textarea class="input" id="f-{{ $key }}-{{ $field->key }}" name="credentials[{{ $key }}][{{ $field->key }}]" rows="6" autocomplete="off" spellcheck="false" style="font-family:ui-monospace,monospace;font-size:12px"></textarea>
                        @else
                            <input class="input" id="f-{{ $key }}-{{ $field->key }}" name="credentials[{{ $key }}][{{ $field->key }}]"
                                   type="{{ $field->type === 'password' ? 'password' : 'text' }}" autocomplete="new-password"
                                   value="{{ $field->type === 'password' ? '' : old("credentials.$key.{$field->key}") }}">
                        @endif
                    </div>
                @endforeach
            </fieldset>
        @endforeach
        <div class="actions">
            <button class="btn btn-primary" type="submit">Tes &amp; Simpan</button>
            <button class="btn" type="submit" name="skip" value="1" formnovalidate>Lewati</button>
        </div>
    </form>
    <script>
        const s = document.getElementById('provider');
        const sync = () => document.querySelectorAll('[data-provider]').forEach(f => { f.hidden = f.dataset.provider !== s.value; f.disabled = f.hidden; });
        s.addEventListener('change', sync); sync();
    </script>
@endsection
