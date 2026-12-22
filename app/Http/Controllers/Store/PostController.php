<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\View\View;

class PostController extends Controller
{
    public function index(): View
    {
        return view('store.posts.index', ['posts' => Post::published()->latest('published_at')->latest('id')->paginate(12)]);
    }

    public function show(string $slug): View
    {
        $post = Post::published()->where('slug', $slug)->firstOrFail();

        return view('store.posts.show', [
            'post' => $post,
            'others' => Post::published()->where('id', '!=', $post->id)->latest('published_at')->limit(3)->get(),
        ]);
    }
}
