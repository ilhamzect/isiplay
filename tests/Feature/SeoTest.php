<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_active_games_and_published_articles_only(): void
    {
        Game::create(['name' => 'Mobile Legends', 'slug' => 'mobile-legends', 'input_fields' => config('isiplay.input_presets.default')]);
        Game::create(['name' => 'Old Game', 'slug' => 'old-game', 'is_active' => false, 'input_fields' => config('isiplay.input_presets.default')]);
        Post::create(['title' => 'Promo', 'slug' => 'promo', 'body' => 'x', 'is_published' => true, 'published_at' => now()->subDay()]);
        Post::create(['title' => 'Draft', 'slug' => 'draft', 'body' => 'x', 'is_published' => true, 'published_at' => now()->addDay()]);

        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertSee('/game/mobile-legends')->assertSee('/artikel/promo')
            ->assertDontSee('old-game')->assertDontSee('/artikel/draft');
    }

    public function test_robots_points_to_the_sitemap_and_keeps_private_areas_out(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin')->assertSee('Disallow: /akun')
            ->assertSee('Sitemap: '.url('/sitemap.xml'));
    }

    public function test_pages_carry_share_metadata(): void
    {
        $game = Game::create(['name' => 'Mobile Legends', 'slug' => 'mobile-legends', 'image' => 'games/ml.png', 'input_fields' => config('isiplay.input_presets.default')]);

        $this->get('/game/'.$game->slug)->assertOk()
            ->assertSee('<meta property="og:title" content="Top Up Mobile Legends">', false)
            ->assertSee('<meta property="og:image" content="'.upload_url('games/ml.png').'">', false)
            ->assertSee('<link rel="canonical" href="'.url('/game/mobile-legends').'">', false);
    }
}
