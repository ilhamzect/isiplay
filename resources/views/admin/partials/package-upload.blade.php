{{-- Zip upload for a theme or add-on. Needs: $action, $label, $warning. --}}
<details class="card card-pad pkg-upload" @if ($errors->has('package') || $errors->has('current_password')) open @endif>
    <summary>{{ lucide('upload') }} {{ $label }}</summary>
    <form method="post" action="{{ $action }}" enctype="multipart/form-data" style="margin-top:14px">
        @csrf
        <p class="muted" style="margin:0 0 12px">{{ $warning }}</p>
        <div class="pkg-upload-row">
            <div class="field">
                <label for="package-file">File .zip</label>
                <input class="input" id="package-file" type="file" name="package" accept=".zip,application/zip" required>
                @error('package')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="current-password">Password kamu</label>
                <input class="input" id="current-password" type="password" name="current_password" autocomplete="current-password" required>
                @error('current_password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <button class="btn btn-primary" type="submit">Pasang</button>
        </div>
    </form>
</details>
