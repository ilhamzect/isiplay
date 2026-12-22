<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(): View
    {
        return view('admin.pages.index', ['pages' => Page::orderBy('sort')->orderBy('title')->get()]);
    }

    public function create(): View
    {
        return view('admin.pages.form', ['page' => new Page(['is_published' => true, 'show_in_footer' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $page = Page::create($this->validated($request, new Page));

        return redirect()->route('admin.pages.edit', $page)->with('ok', 'Halaman dibuat.');
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.form', ['page' => $page]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $page->update($this->validated($request, $page));

        return back()->with('ok', 'Halaman disimpan.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        $page->delete();

        return redirect()->route('admin.pages.index')->with('ok', 'Halaman dihapus.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Page $page): array
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: (string) $request->input('title'))]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', Rule::unique('pages', 'slug')->ignore($page->id)],
            'body' => ['nullable', 'string', 'max:200000'],
            'meta_description' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'integer', 'between:0,9999'],
        ]);

        return $data + [
            'is_published' => $request->boolean('is_published'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'sort' => (int) ($data['sort'] ?? 0),
        ];
    }
}
