# Architecture

Laravel 12, PHP 8.2+. No front-end build step: CSS/JS are plain files under
`public/`; third-party libraries are bundled in `public/vendor/` (no CDN). Queue = `database`, sessions and cache = `file` (the installer runs
before any database exists).

## Layout

| Path | What |
|---|---|
| `app/Domain/*` | Business logic, no HTTP |
| `app/Integrations/*` | Third-party adapters (distributor, payment, notification) |
| `app/Http/Controllers/{Store,Admin,Install,Webhook}` | Storefront, admin panel, wizard, webhooks |
| `app/Support/Install/*` | Installer: first-boot `APP_KEY` + saved settings (`SiteConfig`, `storage/install.json`), requirements, `installed.lock` |
| `app/Support/Settings` + `setting()` | Key/value settings in table `option` |
| `app/Support/HomeSections` | Homepage sections (setting `home.sections`) |
| `app/Support/WebCron` | Scheduled work from web visits when there is no cron |
| `resources/views/store` | Storefront (Blade, server-rendered) |
| `resources/views/admin` | Admin panel |
| `routes/console.php` | Scheduler: order polling, catalog sync, queue drain |

## Domain

- `Ordering/OrderStateMachine` is the **only** way to change
  `orders.status` (row lock, log per transition, idempotent replay). States in
  `OrderStatus`.
- `Ordering/CheckoutService` → `Payment/PaymentService` →
  `Fulfilment/FulfilmentService`:
  1. Checkout validates the game's input form, quotes the price
     (`PricingEngine`), picks suppliers (`SupplierSelector`), creates the
     payment.
  2. A payment webhook (or polling) marks the order paid **once**; underpaid
     or expired payments are rejected.
  3. Fulfilment moves the order to `processing` **before** calling the
     distributor, falls back to the next supplier on a clean failure, refunds
     to the wallet when every supplier fails, and never resends an order whose
     result is unknown (timeout). Job `FulfilOrder` has `tries = 1` on purpose.
- Orders have a `type`: `purchase` (game, through a distributor), `topup`
  (wallet) and `membership` (upgrade). The last two are completed by
  `Account/AccountOrderService`, reusing the same payment flow.
- `Pricing/PricingEngine`: sell price from `price_rules`, most specific wins
  (product > game > category > global), membership-level rules beat generic
  ones; `percent | flat | fixed`, minimum profit, rounding. Tiered default
  markup in setting `pricing.tiers`.
- `Wallet/WalletService` is the **only** writer of `customers.balance|coin`,
  always via a `wallet_transactions` ledger row.
- `Rewards/RewardService`: total spend, level-ups, coins, affiliate
  commission. Reversed automatically when an order is refunded.
- `Catalog/CatalogImporter`: imports/syncs a distributor's price list. A new
  SKU with the same name attaches to the existing product as a fallback
  supplier; vanished SKUs are disabled; price changes are logged. Batched
  (`begin()` caches the list, `step()` writes 25 items) so the admin can show
  progress on shared hosting.
- `Notification/Notifier`: order events → `SendOrderNotification` job →
  enabled providers. A failing provider never affects the order.

## Integrations

`ProviderRegistry::$providers` lists every adapter. Credentials live in table
`integrations` (cast `encrypted:array`, so they depend on `APP_KEY`).

| Type | Adapters |
|---|---|
| Distributor | Digiflazz, VCGamers, Manual (VIP Reseller: adapter kept, hidden in `ProviderRegistry::HIDDEN`) |
| Payment | Midtrans (Core API + Snap), Xendit (Payments API v3), Winpay (SNAP BI, RSA), Manual transfer, Wallet |
| Notification | Fonnte (WhatsApp), SMTP |

Webhooks: `POST /webhooks/payment/{gateway}` and
`POST /webhooks/distributor/{key}` (CSRF-exempt; signature verified by the
adapter). `isiplay:orders-tick` (every minute) polls pending payments and
processing orders as a fallback, and the order page polls while a buyer has it
open.

## Scheduling

One cron line (`schedule:run`) runs everything: `isiplay:orders-tick`,
`isiplay:catalog-sync` (hourly) and `queue:work --stop-when-empty`. After a
webhook or checkout response the queue is also drained in-process
(`DrainQueue` middleware), so paid orders go to the distributor immediately
without a queue daemon.

Cron is optional: every `schedule:run` touches
`storage/cron-heartbeat`. While that is missing or older than five minutes,
`RunWebCron` (web middleware, after the response) lets `App\Support\WebCron`
run `isiplay:orders-tick` and the queue at most once a minute and
`isiplay:catalog-sync` once an hour. The admin dashboard shows the cron line
until a real cron runs. On by default only when `APP_ENV=production`
(what the installer writes); `ISIPLAY_WEB_CRON=true|false` overrides.

## Installer

`/install` is active until `storage/installed.lock` exists. On first request
`Installer::bootEnvironment()` runs before Laravel boots: it makes `APP_KEY`
if neither `.env` nor `storage/install.json` has one, and puts the wizard's
saved values (`SiteConfig`: key, database, store name/URL) into the
environment, where they win over `.env` (Laravel's loader never overwrites a
set variable). `.env` is optional and never written, because on many hosts
it belongs to the FTP user. If `bootstrap/cache` isn't writable, Laravel's
compiled caches go to `storage/framework/cache`. Back up
`storage/install.json`: its `APP_KEY` decrypts provider credentials. Steps: requirements → database (MySQL/MariaDB, migrate + seed) → store
& owner account → distributor → payment → finish. Progress is derived from real
state, so an abandoned wizard resumes at the right step. Steps after the
account require the owner's session.

The installer zip (`php artisan isiplay:build`, which also writes the
`-update.zip` for the updater) contains `vendor/`, so hosting
needs no Composer or terminal: extract into the web root and open the domain.
The root `.htaccess` rewrites every request into `public/` (also from a
subfolder) and denies the rest; on Nginx the domain must point at `public/`.

## Storefront theme

Layout `store/layouts/app.blade.php`; pages fill section `legacy`. Member area
uses `store/account/shell`, auth pages `store/auth/shell`. Theme stylesheets
are in `public/assets/store/legacy/css/` (Isiplay additions in `store.css`).
Colours are CSS variables served by route `store.theme_css`
(`Support/StoreTheme`).

Homepage: the slider (Tampilan Toko), then the sections from
`App\Support\HomeSections`, edited in Admin → Tampilan → Beranda. Each
section is data (`id`, `type`, `enabled` + fields) in setting `home.sections`,
rendered by `resources/views/store/home/{type}.blade.php`. Types: favourites,
trending (best sellers, 30 days), games (all, with type filter and "Show
More"), game_grid (one `games.type`), posts, banner, text (Markdown, HTML
escaped) and faq. No HTML is ever stored. Until the owner saves a layout the
defaults are favourites → trending → games → posts.

### Themes

`App\Support\Themes\ThemeManager`: a theme is `themes/{slug}/theme.json`
plus optional `views/` and `assets/`. The active slug is setting
`theme.active` (default `legacy` = the built-in views). `ThemeViewFinder`
(bound as `view.finder`) resolves `store.*` views from the active theme's
`views/` first, so a theme replaces only the views it ships. Theme assets are
served by route `theme.asset` (`/theme-assets/{slug}/{path}`, extension
allow-list, no path outside `assets/`). Manifest `styles`/`scripts` are added
by the store layout; `colors` are written to `theme.colors` on activation.
Guide: `docs/THEMES.md`.

## Add-ons

`App\Support\Addons\AddonManager`: `addons/{slug}/addon.json` names a
service provider and PSR-4 folders. Enabled slugs are kept in
`storage/addons.json` (not the database) and registered from
`AppServiceProvider::register()`; one that throws while loading is disabled
with its error stored. `ISIPLAY_SAFE_MODE=true` skips all of them.
Extension points: `App\Support\Addons\Hooks` (admin menu, homepage
section types via `HomeSections::types()`, layout slots). Guide:
`docs/ADDONS.md`.

Theme and add-on zips go through `App\Support\Packages\PackageArchive`:
path and symlink checks, per-type file allow-list, size limits, unpacked to a
temp folder and swapped in only when complete. Owner only, password
re-entered, `ISIPLAY_PACKAGE_UPLOAD=false` turns uploads off.

## Admin

`/admin` (guard `web`, model `User`, roles owner | admin | staff; staff see
orders and customers only, enforced by `RequireRole`). Buyers use guard
`customer`. Admin themes: setting `admin.theme` → `<html data-theme>`, colours
in `public/assets/admin/admin.css`. Long lists: `<table data-datatable>` and
`buildPager()` in `public/assets/admin/admin.js`; server-paged lists use
`admin.partials.pager`.

Audit log: `LogAdminActivity` (on every authenticated admin route) writes
each non-GET request to `admin_activity` (route name, user, IP, status,
submitted fields); logins and failed logins come from the auth events. Kept
180 days, pruned on write. Owner reads it in Sistem → Log Aktivitas.

Secrets: `App\Support\Redactor` masks secret-looking keys and the saved
integration credential values in order log payloads/messages
(`OrderLog::saving`), test-connection messages, audit log details and every
`laravel.log` line (`App\Logging\RedactSecrets` tap).

## Conventions

- Money `decimal(15,2)`, displayed via `rupiah()`.
- File paths stored relative to their disk (`uploads` = `public/uploads`).
- Service-owned fields are not in `$fillable`.
- Static admin assets live in `public/assets/admin/`; never create
  `public/admin` (it would shadow the `/admin` route).
- Session cookie name and cache prefix are fixed, not derived from `APP_NAME`
  (the installer renames the app).
- Tests never touch the real `storage` (`isiplay.state_dir`).
