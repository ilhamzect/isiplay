<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Installing code (themes, add-ons) asks for the owner's password again, so a stolen session alone can't. */
trait ConfirmsPassword
{
    protected function confirmPassword(Request $request): void
    {
        if (! Hash::check((string) $request->input('current_password'), (string) $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password salah.']);
        }
    }

    protected function uploadsAllowed(): void
    {
        abort_unless(config('isiplay.package_upload'), 403, 'Upload tema/add-on dimatikan (ISIPLAY_PACKAGE_UPLOAD=false).');
    }
}
