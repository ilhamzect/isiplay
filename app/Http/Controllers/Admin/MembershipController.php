<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MembershipLevel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MembershipController extends Controller
{
    public function index(): View
    {
        return view('admin.membership.index', [
            'levels' => MembershipLevel::withCount('customers')->orderBy('rank')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $level = MembershipLevel::create($data + [
            'slug' => $this->slug($data['name']),
            'is_default' => ! MembershipLevel::exists(),
        ]);

        $this->applyDefault($request, $level);

        return back()->with('ok', 'Level ditambahkan.');
    }

    public function update(Request $request, MembershipLevel $level): RedirectResponse
    {
        $level->update($this->validated($request));
        $this->applyDefault($request, $level);

        return back()->with('ok', 'Level disimpan.');
    }

    public function destroy(MembershipLevel $level): RedirectResponse
    {
        if ($level->is_default) {
            return back()->with('error', 'Level default tidak bisa dihapus. Jadikan level lain default dulu.');
        }
        if ($level->customers()->exists()) {
            return back()->with('error', 'Masih ada pelanggan di level ini.');
        }

        $level->delete();

        return back()->with('ok', 'Level dihapus.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'rank' => ['required', 'integer', 'between:0,1000'],
            'upgrade_price' => ['nullable', 'numeric', 'min:0'],
            'min_total_spend' => ['nullable', 'numeric', 'min:0'],
            'benefits' => ['nullable', 'string', 'max:1000'],
        ]);

        return [
            'name' => $data['name'],
            'rank' => (int) $data['rank'],
            'upgrade_price' => (float) ($data['upgrade_price'] ?? 0),
            'min_total_spend' => ($data['min_total_spend'] ?? '') === '' || $data['min_total_spend'] === null ? null : (float) $data['min_total_spend'],
            'benefits' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['benefits'] ?? ''))))),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /** Exactly one level is the default for new registrations. */
    private function applyDefault(Request $request, MembershipLevel $level): void
    {
        if ($request->boolean('is_default')) {
            MembershipLevel::whereKeyNot($level->id)->update(['is_default' => false]);
            $level->update(['is_default' => true, 'is_active' => true]);
        }
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'level';
        $slug = $base;
        for ($i = 2; MembershipLevel::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
