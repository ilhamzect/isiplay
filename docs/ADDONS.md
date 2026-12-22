# Building an Isiplay add-on

An add-on is a folder with an `addon.json` that points to a Laravel service
provider. Store owners install it from **admin → Sistem → Add-on** (upload the
zipped folder) or by copying the folder into `addons/`, then enable it there.

Start from [`examples/addon-announcement`](examples/addon-announcement).

## addon.json

```json
{
    "name": "Kupon",
    "slug": "kupon",
    "version": "1.0.0",
    "author": "Your name",
    "url": "https://example.com",
    "description": "Shown in the admin add-on list.",
    "requires": "2.0.0",
    "provider": "Acme\\Kupon\\KuponServiceProvider",
    "autoload": { "Acme\\Kupon\\": "src/" }
}
```

`autoload` is PSR-4 (namespace → folder inside the add-on). If the add-on has
Composer dependencies, ship its own `vendor/` folder; `vendor/autoload.php`
is loaded when present. Use a namespace of your own, never `App\`.

## What the provider can do

Everything a Laravel package can: routes, views (`loadViewsFrom`),
migrations (`loadMigrationsFrom`, run when the add-on is enabled), commands,
event listeners, scheduled tasks. Plus these Isiplay hooks
(`App\Support\Addons\Hooks`), called from `boot()`:

```php
// A menu item in the admin sidebar (under "Add-on"), for these roles.
Hooks::adminMenu('Kupon', 'kupon.index', 'ticket', ['owner', 'admin']);

// A homepage section type, offered in admin → Beranda.
Hooks::homeSection('countdown', [
    'label' => 'Countdown',
    'icon' => 'timer',                     // a Lucide icon in resources/icons/lucide
    'help' => 'Hitung mundur promo.',
    'single' => false,                     // true: at most one on the page
    'fields' => ['title' => 'PROMO', 'body' => null, 'url' => null],
    'view' => 'kupon::countdown',          // gets $section
]);

// Extra HTML in a layout slot: store.head, store.body_end, admin.dashboard.
Hooks::slot('store.head', fn () => view('kupon::meta'));
```

Section fields can only be ones the Beranda editor already knows how to edit
and validate: `title`, `subtitle`, `limit`, `per_page`, `game_type`,
`filter`, `image`, `url`, `alt`, `body`, `align`, `items`.

Admin pages: put routes behind `['web', 'auth:web', RequireRole::class.':owner,admin']`
and extend `admin.layouts.app`. Forms need `@csrf`.

## Rules

- Never change orders, balances or prices behind the core's back: go through
  `OrderStateMachine`, `WalletService`, `PricingEngine`.
- Work on MySQL/MariaDB and SQLite.
- No phone-home, licence checks against the core, or third-party CDNs.
  A paid add-on may check its own licence for updates, but must keep working
  when that server is unreachable.
- Prefix your tables (`kupon_…`).

## Safety

An add-on runs PHP with full access to the store. So: only the owner can
install one, the owner re-enters their password, and uploads can be turned
off with `ISIPLAY_PACKAGE_UPLOAD=false`. Packages can't contain dotfiles
(`.htaccess`, `.user.ini`) or `.phar` files.

If an add-on throws while loading, Isiplay disables it and shows the error
in admin. If it breaks the site anyway (a fatal error), set
`ISIPLAY_SAFE_MODE=true` in `.env`: no add-on is loaded, and you can disable
or delete it from admin. The list of enabled add-ons is
`storage/addons.json`; deleting a slug from it has the same effect.

Disabling an add-on keeps its data; deleting it removes the files, not its
tables.
