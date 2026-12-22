<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Header search box: games by name. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        if (mb_strlen($term) < 2) {
            return response()->json(['games' => []]);
        }

        $games = Game::active()
            ->whereHas('products', fn ($q) => $q->where('is_active', true))
            ->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')
            ->orderBy('sort')->orderBy('name')->limit(8)
            ->get(['name', 'slug', 'image']);

        return response()->json(['games' => $games->map(fn (Game $g) => [
            'name' => $g->name,
            'url' => route('store.game', $g),
            'image' => $g->image ? upload_url($g->image) : asset('assets/store/legacy/img/default.png'),
        ])]);
    }
}
