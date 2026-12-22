{{-- Checkout form builder: what the buyer fills in under "Account Information". --}}
@if (! empty($formLocked))
    {{-- The distributor defines this form and re-applies it on every sync, so it is shown as is. --}}
    @forelse ($game->input_fields ?? [] as $field)
        <div class="field-row">
            <div><label>Form Type</label><input class="input" value="{{ ($field['type'] ?? 'text') === 'select' ? 'Select Option' : 'Free Input' }}" disabled></div>
            <div><label>Form Key</label><input class="input" value="{{ $field['key'] ?? '' }}" disabled></div>
            <div><label>Form Title</label><input class="input" value="{{ $field['label'] ?? '' }}" disabled></div>
            <div><label>Select Value</label><input class="input" value="{{ implode(', ', array_map(fn ($o) => is_array($o) ? ($o['value'] ?? '') : $o, (array) ($field['options'] ?? []))) }}" disabled></div>
            <span></span>
        </div>
    @empty
        <div class="empty" style="padding:12px 0;text-align:left">Game ini tidak memerlukan data akun.</div>
    @endforelse
    <div class="badge" style="margin-top:4px">Mengikuti distributor</div>
@else
<input type="hidden" name="fields_present" value="1">
<div id="fields">
    @foreach (old('fields', $game->input_fields ?? []) as $i => $field)
        <div class="field-row">
            <div><label>Form Type</label>
                <select class="input" name="fields[{{ $i }}][type]">
                    <option value="text" @selected(($field['type'] ?? 'text') !== 'select')>Free Input</option>
                    <option value="select" @selected(($field['type'] ?? '') === 'select')>Select Option</option>
                </select>
            </div>
            <div><label>Form Key</label><input class="input" name="fields[{{ $i }}][key]" value="{{ $field['key'] ?? '' }}" maxlength="40"></div>
            <div><label>Form Title</label><input class="input" name="fields[{{ $i }}][label]" value="{{ $field['label'] ?? '' }}" maxlength="60"></div>
            <div><label>Select Value</label><input class="input" name="fields[{{ $i }}][options]" value="{{ is_array($field['options'] ?? null) ? implode(', ', array_map(fn ($o) => is_array($o) ? ($o['value'] ?? '') : $o, $field['options'])) : ($field['options'] ?? '') }}" placeholder="A, B, C"></div>
            <button type="button" class="icon-btn" data-remove aria-label="Hapus input">×</button>
        </div>
    @endforeach
</div>
<button type="button" class="btn" id="add-field">+ Add Input</button>

<template id="field-tpl">
    <div class="field-row">
        <div><label>Form Type</label>
            <select class="input" name="fields[__i__][type]"><option value="text">Free Input</option><option value="select">Select Option</option></select>
        </div>
        <div><label>Form Key</label><input class="input" name="fields[__i__][key]" maxlength="40"></div>
        <div><label>Form Title</label><input class="input" name="fields[__i__][label]" maxlength="60"></div>
        <div><label>Select Value</label><input class="input" name="fields[__i__][options]" placeholder="A, B, C"></div>
        <button type="button" class="icon-btn" data-remove aria-label="Hapus input">×</button>
    </div>
</template>

<script>
(() => {
    const wrap = document.getElementById('fields');
    let n = wrap.children.length + 100;
    document.getElementById('add-field').addEventListener('click', () => {
        wrap.insertAdjacentHTML('beforeend', document.getElementById('field-tpl').innerHTML.replaceAll('__i__', n++));
    });
    wrap.addEventListener('click', e => { if (e.target.closest('[data-remove]')) e.target.closest('.field-row').remove(); });
    wrap.addEventListener('input', e => {
        if (e.target.name && e.target.name.endsWith('[key]')) {
            e.target.value = e.target.value.toLowerCase().replace(/[\s-]+/g, '_').replace(/[^a-z0-9_]/g, '');
        }
    });
})();
</script>
@endif
