# Isiplay

**Self-hosted game top-up store.** Install it on your own hosting, connect the
distributors and payment gateways you already have accounts with, and run your
store from a built-in admin panel. One install = one store. No SaaS, no
middleman: credentials, money and customers stay yours.

> Status: **v2 beta**. The core flow works end to end. Midtrans and Xendit were
> tried with sandbox accounts; most other adapters have mainly been tested
> against faked HTTP. Try a small real order before you open your store.
> See [docs/ROADMAP.md](docs/ROADMAP.md).

Download, changelog and user guide (Indonesian): [isiplay.dev](https://isiplay.dev).

## Features

- **Storefront**: game catalog, checkout with account-ID check, payment page
  (QR / VA / manual transfer / wallet balance), order tracking, price list,
  articles, static pages, member area (wallet top-up, membership levels,
  affiliate links, coins).
- **Admin panel**: dashboard, orders, customers, catalog ("Etalase") with
  inline editing and bulk actions, POS, pricing rules and tiered markup,
  articles, store theme colours, notification templates, staff
  roles.
- **Distributors**: Digiflazz, VCGamers, manual fulfilment.
  Multiple distributors per product with automatic fallback.
- **Payments**: Midtrans (Core API + Snap), Xendit, Winpay (SNAP BI), manual bank
  transfer, wallet balance.
- **Notifications**: WhatsApp (Fonnte) and email (SMTP), editable templates.
- **Homepage editor**: add, reorder and hide sections (favourites, trending,
  all games, game grid per type, banners, text, FAQ, latest articles).
- **No-terminal install**: extract the zip into `public_html`, open the
  domain, follow the wizard. No command line, no Composer. Built for
  MySQL/MariaDB on ordinary shared hosting.
- **Themes and add-ons**: install from a zip in admin. A
  theme can restyle the store or replace any storefront view; an add-on is a
  Laravel service provider with hooks into the admin menu, homepage sections
  and layouts.
- **Works without cron**: scheduled work (payment polling, order status,
  catalog sync) runs from store visits until you add the one cron line.

The admin and storefront UI are in Indonesian.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `gd` or `imagick`, plus `openssl`,
  `mbstring`, `curl`, `fileinfo`, `bcmath`, `zip`, `ctype`, `json`, `tokenizer`,
  `xml` (the installer checks them)
- MySQL 5.7+ or MariaDB 10.3+ (SQLite is only for the test suite and local
  development)
- Apache with `mod_rewrite` (LiteSpeed works too) for the extract-and-go
  install; on Nginx point the domain at `public/`
- Composer only when installing from source
- A cron entry is recommended but optional

## Install

### From a release zip (hosting)

1. Create an empty MySQL database and user in your hosting panel.
2. Download `isiplay-<version>.zip` from [isiplay.dev](https://isiplay.dev/update), upload it to `public_html` (or a
   subfolder) and extract it there. The root `.htaccess` sends every request
   into `public/` and keeps the rest of the files private.
3. Open your domain and follow the wizard. Only `storage/` and
   `public/uploads/` need to be writable by the web server; `.env` never
   does (the wizard saves its settings, including `APP_KEY`, in
   `storage/install.json`). It walks you through: server check → database → store & owner account →
   distributor → payment → done.
4. Recommended: add the cron line shown at the end (and on the admin
   dashboard until it runs):
   ```
   * * * * * cd /path/to/isiplay && php artisan schedule:run >> /dev/null 2>&1
   ```
   Until then the store runs the same work from visitor traffic.

On Nginx, or if you can choose the document root, point the domain at the
`public/` folder instead.

### From source (development)

```bash
git clone https://github.com/ilhamzect/isiplay.git && cd isiplay
composer install
cp .env.example .env
# set APP_ENV=local, APP_DEBUG=true
mysql -e "CREATE DATABASE isiplay"   # or create it in phpMyAdmin / your panel
php artisan serve           # open http://127.0.0.1:8000/install, pick MySQL
php artisan isiplay:demo    # optional: sample games and payment methods
```

Run the tests with `php artisan test` (SQLite in memory; they never touch
your `.env` or `storage/`).

Build a release with `php artisan isiplay:build`. It writes two zips to
`build/`: `isiplay-<version>.zip` (installer, for a new store) and
`isiplay-<version>-update.zip` (app code only, for admin → Sistem →
Pembaruan). See `docs/UPDATES.md`.

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): code layout, order flow,
  adapters, homepage sections, installer
- [docs/THEMES.md](docs/THEMES.md) and [docs/ADDONS.md](docs/ADDONS.md):
  building themes and add-ons
- [docs/ROADMAP.md](docs/ROADMAP.md): what's done and what's next
- [CONTRIBUTING.md](CONTRIBUTING.md): how to add a distributor or payment
  adapter, coding conventions

## Feedback

Bugs and ideas: open an [issue](https://github.com/ilhamzect/isiplay/issues).
Security problems: see [SECURITY.md](SECURITY.md), never a public issue.

## License

[MIT](LICENSE). Bundled third-party assets keep their own licenses (Font
Awesome Free, Lucide, Bootstrap, jQuery, Slick, Poppins); see the `LICENSE`
files next to them in `public/vendor/` and `resources/icons/`. Payment and bank
logos and game names belong to their owners and don't imply a partnership.
