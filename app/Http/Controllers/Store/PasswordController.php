<?php

namespace App\Http\Controllers\Store;

use App\Domain\Notification\Notifier;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/** Buyer password reset. The link goes out over whichever notification channel the store has (email and/or WhatsApp). */
class PasswordController extends Controller
{
    public function request(Notifier $notifier): View
    {
        return view('store.auth.forgot', ['available' => $notifier->hasChannel()]);
    }

    public function send(Request $request, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $customer = Customer::where('email', $data['email'])->where('status', 'active')->first();

        if ($customer) {
            $token = Password::broker('customers')->createToken($customer);
            $link = route('store.password.reset', ['token' => $token, 'email' => $customer->email]);
            $store = setting('store.name', config('app.name'));

            $notifier->deliver($customer->phone, $customer->email, "Reset password {$store}",
                "Halo {$customer->name},\n\nBuka tautan ini untuk membuat password baru (berlaku 60 menit):\n{$link}\n\nAbaikan pesan ini kalau kamu tidak memintanya.");
        }

        // Same answer whether or not the email exists.
        return back()->with('ok', 'Kalau email terdaftar, tautan reset sudah kami kirim.');
    }

    public function form(Request $request, string $token): View
    {
        return view('store.auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker('customers')->reset($data + ['password_confirmation' => $request->input('password_confirmation')],
            function (Customer $customer, string $password) {
                $customer->forceFill(['password' => $password, 'remember_token' => null])->save();
                event(new PasswordReset($customer));
            });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('store.login')->with('ok', 'Password berhasil diganti. Silakan masuk.')
            : back()->withInput(['email' => $data['email']])->withErrors(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa.']);
    }
}
