<div class="field">
    <label for="c-{{ $key }}">{{ $fields[$key][0] }}</label>
    <div style="display:flex;gap:8px">
        <input type="color" class="color-pick" value="{{ old('colors.'.$key, $colors[$key]) }}" aria-label="{{ $fields[$key][0] }}">
        <input class="input color-text" id="c-{{ $key }}" name="colors[{{ $key }}]" value="{{ old('colors.'.$key, $colors[$key]) }}" maxlength="7" placeholder="#XXXXXX">
    </div>
</div>
