<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use App\Support\StoreTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Storefront look: theme colours, hero background and the homepage slider. */
class ThemeController extends Controller
{
    private const MAX_SLIDES = 8;

    public function edit(StoreTheme $theme, Settings $settings): View
    {
        return view('admin.theme.edit', [
            'fields' => StoreTheme::COLORS,
            'colors' => $theme->colors(),
            'background' => $settings->get('theme.background'),
            'sliders' => array_values((array) $settings->get('store.sliders', [])),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'colors' => ['required', 'array'],
            'colors.*' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'background' => ['nullable', 'image', 'max:4096'],
            'sliders' => ['nullable', 'array', 'max:'.self::MAX_SLIDES],
            'sliders.*.url' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#'],
            'sliders.*.image' => ['nullable', 'image', 'max:4096'],
            'sliders.*.keep' => ['nullable', 'string', 'max:255'],
        ], [
            'colors.*.regex' => 'Warna harus berformat #RRGGBB.',
            'sliders.*.url.regex' => 'Link slider harus diawali http://, https://, atau /.',
        ]);

        $old = array_column((array) $settings->get('store.sliders', []), 'image');
        $sliders = [];

        foreach ($data['sliders'] ?? [] as $i => $slide) {
            $image = $request->hasFile("sliders.{$i}.image")
                ? $request->file("sliders.{$i}.image")->store('sliders', 'uploads')
                // An existing slide is kept only by a path this store already owns.
                : (in_array($slide['keep'] ?? null, $old, true) ? $slide['keep'] : null);

            if ($image) {
                $sliders[] = ['image' => $image, 'url' => $slide['url'] ?? null];
            }
        }

        foreach (array_diff($old, array_column($sliders, 'image')) as $removed) {
            Storage::disk('uploads')->delete($removed);
        }

        $values = [
            'theme.colors' => array_intersect_key(array_filter($data['colors']), StoreTheme::COLORS),
            'store.sliders' => $sliders,
        ];

        if ($request->hasFile('background')) {
            if ($current = $settings->get('theme.background')) {
                Storage::disk('uploads')->delete($current);
            }
            $values['theme.background'] = $request->file('background')->store('theme', 'uploads');
        } elseif ($request->boolean('background_remove') && ($current = $settings->get('theme.background'))) {
            Storage::disk('uploads')->delete($current);
            $values['theme.background'] = null;
        }

        $settings->setMany($values);

        return back()->with('ok', 'Tampilan toko disimpan.');
    }
}
