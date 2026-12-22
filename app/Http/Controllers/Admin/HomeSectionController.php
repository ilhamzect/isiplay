<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Support\HomeSections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → Tampilan → Beranda: the homepage's sections, their order and content. */
class HomeSectionController extends Controller
{
    public function edit(Request $request, HomeSections $home): View
    {
        return view('admin.home.edit', [
            // After a validation error, show what was typed instead of the saved page.
            'sections' => $this->fromOldInput($request->old('sections')) ?? $home->all(),
            'types' => HomeSections::types(),
            'gameTypes' => Game::TYPES,
        ]);
    }

    public function update(Request $request, HomeSections $home): RedirectResponse
    {
        $home->save($home->fromRequest($request));

        return back()->with('ok', 'Beranda disimpan.');
    }

    public function reset(HomeSections $home): RedirectResponse
    {
        $home->save(HomeSections::defaults());

        return back()->with('ok', 'Beranda dikembalikan ke susunan bawaan.');
    }

    /** @return list<array<string, mixed>>|null */
    private function fromOldInput(mixed $old): ?array
    {
        if (! is_array($old)) {
            return null;
        }

        $sections = [];
        foreach ($old as $id => $row) {
            if (! is_array($row) || ! isset(HomeSections::types()[$row['type'] ?? null]) || ! preg_match('/^s[a-z0-9]{8}$/', (string) $id)) {
                continue;
            }
            $base = HomeSections::make($row['type'], (string) $id);
            $section = array_intersect_key($row, $base) + $base;
            $section['enabled'] = ! empty($row['enabled']);
            if (array_key_exists('filter', $base)) {
                $section['filter'] = ! empty($row['filter']);
            }
            if (array_key_exists('items', $base)) {
                $section['items'] = array_values(array_filter((array) ($row['items'] ?? []), 'is_array'));
                $section['items'] = array_map(fn ($i) => ['q' => (string) ($i['q'] ?? ''), 'a' => (string) ($i['a'] ?? '')], $section['items']);
            }
            $sections[] = $section;
        }

        return $sections;
    }
}
