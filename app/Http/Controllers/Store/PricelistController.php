<?php

namespace App\Http\Controllers\Store;

use App\Domain\Ordering\CheckoutService;
use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PricelistController extends Controller
{
    public function __invoke(Request $request, CheckoutService $checkout): View
    {
        $games = Game::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']);
        $game = $games->firstWhere('slug', $request->query('game')) ?? $games->first();
        $customer = $request->user('customer')?->load('membershipLevel');

        $rows = $game
            ? $game->products()->where('is_active', true)->with('suppliers')->orderBy('sort')->orderBy('id')->get()
                ->map(fn ($product) => ['name' => $product->setRelation('game', $game)->name, 'group' => $product->group_name] + ($checkout->quoteDetail($product, $customer) ?? ['price' => null, 'regular' => null]))
                ->filter(fn ($row) => $row['price'] !== null)->values()
            : collect();

        return view('store.pricelist', ['games' => $games, 'game' => $game, 'rows' => $rows]);
    }
}
