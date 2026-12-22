<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\SortsTable;
use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    use SortsTable;

    public function index(Request $request): View
    {
        $posts = Post::query()
            ->when($request->q, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$term}%")->orWhere('category', 'like', "%{$term}%")))
            ->tap(fn ($q) => $this->sortTable($q, $request, [
                'title' => 'title', 'category' => 'category', 'published' => 'published_at', 'status' => 'is_published',
            ], 'published'))
            ->paginate(20)->withQueryString();

        return view('admin.posts.index', ['posts' => $posts]);
    }

    public function create(): View
    {
        return view('admin.posts.form', ['post' => new Post(['is_published' => true, 'published_at' => now()])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $post = new Post;
        $this->save($post, $request);

        return redirect()->route('admin.posts.edit', $post)->with('ok', 'Artikel dibuat.');
    }

    public function edit(Post $post): View
    {
        return view('admin.posts.form', ['post' => $post]);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->save($post, $request);

        return back()->with('ok', 'Artikel disimpan.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        if ($post->image) {
            Storage::disk('uploads')->delete($post->image);
        }
        $post->delete();

        return redirect()->route('admin.posts.index')->with('ok', 'Artikel dihapus.');
    }

    private function save(Post $post, Request $request): void
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: (string) $request->input('title'))]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', Rule::unique('posts', 'slug')->ignore($post->id)],
            'category' => ['nullable', 'string', 'max:60'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:200000'],
            'published_at' => ['nullable', 'date'],
            'image' => ['nullable', 'image', 'max:2048'],
        ]);

        $post->fill([
            'title' => $data['title'],
            'slug' => $data['slug'],
            'category' => $data['category'] ?? null,
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'] ?? null,
            'is_published' => $request->boolean('is_published'),
            'published_at' => isset($data['published_at']) ? Carbon::parse($data['published_at']) : ($post->published_at ?? now()),
        ]);

        if ($request->hasFile('image')) {
            if ($post->image) {
                Storage::disk('uploads')->delete($post->image);
            }
            $post->image = $request->file('image')->store('posts', 'uploads');
        }

        $post->save();
    }
}
