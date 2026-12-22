<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Support\StoreTheme;
use Illuminate\Http\Response;

class ThemeController extends Controller
{
    public function __invoke(StoreTheme $theme): Response
    {
        return response($theme->css(), 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
