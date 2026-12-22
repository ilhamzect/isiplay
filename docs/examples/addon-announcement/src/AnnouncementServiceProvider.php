<?php

namespace Isiplay\Announcement;

use App\Http\Middleware\RequireRole;
use App\Support\Addons\Hooks;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AnnouncementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Views: announcement::section, announcement::admin
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'announcement');

        // A migrations folder would be loaded like this; Isiplay runs it when the add-on is enabled.
        // $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // New homepage section, added from admin → Beranda like the built-in ones.
        Hooks::homeSection('announcement', [
            'label' => 'Pengumuman',
            'icon' => 'bell',
            'help' => 'Bar pengumuman dengan link (dari add-on Pengumuman).',
            'fields' => ['title' => 'Promo akhir pekan: diskon 10% semua game!', 'url' => null],
            'view' => 'announcement::section',
        ]);

        // A page in the admin panel, with its own menu item.
        Route::middleware(['web', 'auth:web', RequireRole::class.':owner,admin'])
            ->get('admin/announcement', fn () => view('announcement::admin'))
            ->name('announcement.admin');
        Hooks::adminMenu('Pengumuman', 'announcement.admin', 'bell');

        // Extra markup in the storefront <head>.
        Hooks::slot('store.head', fn () => '<meta name="isiplay-addon" content="announcement">');
    }
}
