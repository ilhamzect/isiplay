<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Admin panel accounts. Owner only. */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->ownerOnly($request);

        return view('admin.users.index', ['users' => User::orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_STAFF])],
            'password' => ['required', Password::min(8)],
        ]);

        User::create($data + ['is_active' => true]);

        return back()->with('ok', 'Akun ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ownerOnly($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in([User::ROLE_OWNER, User::ROLE_ADMIN, User::ROLE_STAFF])],
            'password' => ['nullable', Password::min(8)],
        ]);

        $active = $request->boolean('is_active');

        // The store must always keep one owner who can sign in.
        $losesOwner = $user->role === User::ROLE_OWNER && ($data['role'] !== User::ROLE_OWNER || ! $active);
        if ($losesOwner && ! User::where('role', User::ROLE_OWNER)->where('is_active', true)->whereKeyNot($user->id)->exists()) {
            return back()->with('error', 'Harus ada minimal satu owner aktif.');
        }

        $user->update(array_filter(['name' => $data['name'], 'role' => $data['role'], 'password' => $data['password'] ?? null]) + ['is_active' => $active]);

        return back()->with('ok', 'Akun disimpan.');
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user()->role === User::ROLE_OWNER, 403);
    }
}
