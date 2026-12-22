<?php

namespace App\Http\Controllers\Store;

use App\Domain\Ordering\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Order;
use App\Models\Post;
use App\Support\HomeSections;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(HomeSections $home): View
    {
        $games = Game::active()
            ->whereHas('products', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort')->orderBy('name')
            ->get();

        $sections = collect($home->all())->where('enabled', true)->values();
        $postLimit = (int) ($sections->firstWhere('type', 'posts')['limit'] ?? 0);
        $trendLimit = (int) ($sections->firstWhere('type', 'trending')['limit'] ?? 0);

        return view('store.home', [
            'sliders' => $this->sliders(),
            'sections' => $sections,
            'games' => $games,
            'favourites' => $games->where('is_featured', true)->values(),
            'trending' => $trendLimit > 0 ? $this->trending($games, $this->sold(), $trendLimit) : collect(),
            'types' => collect(Game::TYPES)->only($games->pluck('type')->unique()->all()),
            'posts' => $postLimit > 0 ? Post::published()->latest('published_at')->latest('id')->limit($postLimit)->get() : collect(),
        ]);
    }

    /** @return list<array{image:string, url:?string}> */
    private function sliders(): array
    {
        return collect((array) setting('store.sliders', []))
            ->filter(fn ($s) => is_array($s) && ! empty($s['image']))
            ->map(fn (array $s) => ['image' => (string) upload_url($s['image']), 'url' => $s['url'] ?? null])
            ->values()->all();
    }

    /** Successful purchases per game over the last 30 days. */
    private function sold(): Collection
    {
        return Order::query()
            ->where('type', Order::TYPE_PURCHASE)
            ->where('status', OrderStatus::Success->value)
            ->where('created_at', '>=', now()->subDays(30))
            ->whereNotNull('game_id')
            ->selectRaw('game_id, count(*) as sold')
            ->groupBy('game_id')
            ->pluck('sold', 'game_id');
    }

    /** Best sellers; favourites, then the catalog order, fill the gaps. */
    private function trending(Collection $games, Collection $sold, int $limit): Collection
    {
        return $games
            ->sortByDesc(fn (Game $g) => [(int) ($sold[$g->id] ?? 0), (int) $g->is_featured])
            ->take($limit)->values();
    }
}
