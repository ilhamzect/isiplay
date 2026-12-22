<?php

return [

    // Release version; isiplay:build stamps it (plus build time and commit) into storage/version.json.
    'version' => '2.1.0',

    // Admin panel themes (setting `admin.theme`). The colours here only draw the
    // picker; the themes themselves live in public/assets/admin/admin.css.
    'admin_themes' => [
        'editorial' => ['label' => 'Editorial', 'bg' => '#ffffff', 'sidebar' => '#ffffff', 'accent' => '#8a4ccf'],
        'light' => ['label' => 'Terang', 'bg' => '#f5f6f8', 'sidebar' => '#15171c', 'accent' => '#5b3df5'],
        'dark' => ['label' => 'Gelap', 'bg' => '#0f1115', 'sidebar' => '#0a0b0e', 'accent' => '#7c6cff'],
        'midnight' => ['label' => 'Midnight', 'bg' => '#0b1220', 'sidebar' => '#070c17', 'accent' => '#3b82f6'],
        'forest' => ['label' => 'Forest', 'bg' => '#f3f6f4', 'sidebar' => '#0f2a22', 'accent' => '#0f8a5f'],
        'sunset' => ['label' => 'Sunset', 'bg' => '#faf5f2', 'sidebar' => '#2b1a22', 'accent' => '#e2552b'],
        'ocean' => ['label' => 'Ocean', 'bg' => '#f2f6fa', 'sidebar' => '#0e2433', 'accent' => '#0b7fc2'],
    ],

    // Default markup by cost, as the original Isiplay store did it: `max` is
    // the upper bound of the tier (null = no limit). Copied into the
    // `pricing.tiers` setting when the store turns tiered markup on.
    'markup_tiers' => [
        ['max' => 10000, 'percent' => 8],
        ['max' => 25000, 'percent' => 6],
        ['max' => 50000, 'percent' => 5],
        ['max' => 100000, 'percent' => 4.5],
        ['max' => 500000, 'percent' => 3.5],
        ['max' => 1000000, 'percent' => 2.5],
        ['max' => null, 'percent' => 1.5],
    ],

    // null = decided by storage/installed.lock. Tests force it via env.
    'installed' => env('ISIPLAY_INSTALLED'),

    // Overridable so tests never touch the real files.
    'state_dir' => null,     // default: storage_path() — installed.lock, install.json

    // Run scheduled work from web visits while no real cron is calling
    // `schedule:run`. Switches itself off once cron runs.
    // Off by default outside production, so `php artisan serve` against a
    // shared database never polls orders or syncs catalogs by surprise.
    // Themes (themes/{slug}/theme.json) and add-ons (addons/{slug}/addon.json).
    'themes_path' => null,   // default: base_path('themes')
    'bundled_themes_path' => null,   // default: resource_path('themes'), themes that ship with Isiplay
    'addons_path' => null,   // default: base_path('addons')
    // Installing a theme / add-on zip from admin. Both can run PHP;
    // turn off to only allow copying folders by hand.
    'package_upload' => (bool) env('ISIPLAY_PACKAGE_UPLOAD', true),
    // Skip every add-on (to recover from one that breaks the site).
    'safe_mode' => (bool) env('ISIPLAY_SAFE_MODE', false),

    // Admin → Sistem → Pembaruan ("Cek pembaruan" links to Updater::UPDATE_URL;
    // the store never requests it itself). Overridable so tests never touch real files.
    'update_root' => null,   // default: base_path()
    'update_dir' => null,    // default: storage_path('framework/updates')

    'web_cron' => (bool) env('ISIPLAY_WEB_CRON', env('APP_ENV', 'production') === 'production'),

    /*
    | Checkout form per game, used when the distributor doesn't define one.
    | Keyed by game slug. Canonical keys: user_id, zone.
    */
    'input_presets' => [
        'default' => [
            ['key' => 'user_id', 'label' => 'User ID', 'type' => 'text', 'required' => true],
        ],
        'with_zone' => [
            ['key' => 'user_id', 'label' => 'User ID', 'type' => 'text', 'required' => true],
            ['key' => 'zone', 'label' => 'Zone ID', 'type' => 'text', 'required' => true],
        ],
        'with_server' => [
            ['key' => 'user_id', 'label' => 'User ID', 'type' => 'text', 'required' => true],
            ['key' => 'zone', 'label' => 'Server', 'type' => 'text', 'required' => true],
        ],
    ],

    'game_presets' => [
        'mobile-legends' => 'with_zone',
        'mobile-legends-vilog' => 'with_zone',
        'genshin-impact' => 'with_server',
        'honkai-star-rail' => 'with_server',
        'ragnarok-m-eternal-love' => 'with_server',
        'lifeafter' => 'with_server',
        'tower-of-fantasy' => 'with_server',
    ],

    /*
    | Order messages. Bodies are the defaults; the admin can override or switch
    | off each one (stored in the `notify.templates` setting).
    | Placeholders: {store} {invoice} {product} {target} {nickname} {total}
    | {status} {payment} {sn} {url}
    */
    'notifications' => [
        'templates' => [
            'order_created' => "Halo, pesanan kamu di {store} sudah dibuat.\n\nInvoice: {invoice}\nProduk: {product}\nTotal: {total}\nPembayaran: {payment}\n\nSelesaikan pembayaran di sini:\n{url}",
            'order_paid' => "Pembayaran {invoice} sudah kami terima. Pesanan {product} sedang diproses.\n\n{url}",
            'order_success' => "Pesanan {invoice} berhasil.\n\nProduk: {product}\nTujuan: {target}\nSN/Kode: {sn}\n\nTerima kasih sudah belanja di {store}.",
            'order_failed' => "Mohon maaf, pesanan {invoice} ({product}) gagal diproses. Tim kami akan menindaklanjuti.\n\n{url}",
            'order_refunded' => "Dana pesanan {invoice} sebesar {total} sudah dikembalikan.\n\n{url}",
        ],
        'subjects' => [
            'order_created' => 'Menunggu pembayaran',
            'order_paid' => 'Pembayaran diterima',
            'order_success' => 'Pesanan berhasil',
            'order_failed' => 'Pesanan gagal',
            'order_refunded' => 'Dana dikembalikan',
        ],
        'labels' => [
            'order_created' => 'Pesanan dibuat',
            'order_paid' => 'Pembayaran diterima',
            'order_success' => 'Pesanan berhasil',
            'order_failed' => 'Pesanan gagal',
            'order_refunded' => 'Refund',
        ],
        // Also sent to the store owner's own number / email.
        'admin_events' => ['order_failed'],
    ],
];
