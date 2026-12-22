<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __invoke(string $slug): View
    {
        return view('store.page', ['page' => Page::published()->where('slug', $slug)->firstOrFail()]);
    }
}
