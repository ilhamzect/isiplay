<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** sitemap.xml and robots.txt, built from the store's own URLs (subfolder installs included). */
class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $xml = Cache::remember('isiplay.sitemap.'.md5(url('/')), now()->addHour(), function () {
            $urls = [
                ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0'],
                ['loc' => route('store.pricelist'), 'changefreq' => 'daily', 'priority' => '0.6'],
            ];
            foreach (Game::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['slug', 'updated_at']) as $game) {
                $urls[] = ['loc' => route('store.game', $game->slug), 'lastmod' => $game->updated_at, 'changefreq' => 'weekly', 'priority' => '0.9'];
            }
            $posts = Post::published()->latest('published_at')->get(['slug', 'updated_at']);
            if ($posts->isNotEmpty()) {
                $urls[] = ['loc' => route('store.posts.index'), 'lastmod' => $posts->max('updated_at'), 'changefreq' => 'weekly', 'priority' => '0.5'];
            }
            foreach ($posts as $post) {
                $urls[] = ['loc' => route('store.posts.show', $post->slug), 'lastmod' => $post->updated_at, 'changefreq' => 'monthly', 'priority' => '0.5'];
            }
            foreach (Page::published()->get(['slug', 'updated_at']) as $page) {
                $urls[] = ['loc' => route('store.page', $page->slug), 'lastmod' => $page->updated_at, 'changefreq' => 'monthly', 'priority' => '0.3'];
            }

            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
            foreach ($urls as $u) {
                $out .= '  <url><loc>'.e($u['loc']).'</loc>'
                    .(! empty($u['lastmod']) ? '<lastmod>'.$u['lastmod']->toAtomString().'</lastmod>' : '')
                    .'<changefreq>'.$u['changefreq'].'</changefreq><priority>'.$u['priority'].'</priority></url>'."\n";
            }

            return $out.'</urlset>'."\n";
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function robots(): Response
    {
        $base = rtrim(parse_url(url('/'), PHP_URL_PATH) ?: '', '/');
        $lines = ['User-agent: *'];
        foreach (['/admin', '/akun', '/install', '/order/', '/cek-transaksi', '/cari-game', '/theme-assets/'] as $path) {
            $lines[] = 'Disallow: '.$base.$path;
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.route('store.sitemap');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
