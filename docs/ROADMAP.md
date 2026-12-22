# Roadmap

## Done (v2 beta)

- Fresh Laravel 12 app, single store per install, no external service
  required to run.
- Domain core: state machine, pricing engine, supplier fallback, wallet
  ledger, rewards (membership, affiliate, coins), invoice numbers.
- Distributors: Digiflazz, VIP Reseller, VCGamers, Manual. Catalog import with
  progress, hourly sync.
- Payments: Midtrans (Core API + Snap), Xendit, Winpay (SNAP BI), manual transfer, wallet.
  Webhooks + polling fallback.
- Notifications: Fonnte (WhatsApp), Gmail (App Password), SMTP, editable templates per event.
- Storefront: catalog, checkout, payment page, order tracking, price list,
  member area, articles, static pages, theme presets.
- Admin: dashboard, orders, customers, Etalase (catalog CMS) with inline edit,
  bulk actions and POS, price rules, articles, theme, staff roles, admin
  themes.
- Installer wizard (MySQL/SQLite), release zip (`isiplay:build`).
- Homepage editor: sections (favourites, trending, all games, game grid,
  banner, text, FAQ, articles) that the owner adds, reorders and hides.
- No-terminal install from the zip (subfolders too) and web cron when the
  hosting has no cron job; a secret cron URL (`/cron/{token}`) for free URL
  cron services when the hosting has no cron panel.
- Admin tables: client-side sort/search/pager everywhere, server-side sort on
  the paginated lists (orders, customers, articles, activity).
- All assets served locally from Isiplay itself; no licence server or
  phone-home.
- Themes (`themes/`, install from zip, override any storefront view) and
  add-ons (`addons/`, service provider + hooks), with guides and examples in
  `docs/`.
- Admin audit log; provider secrets masked in order logs and log files.
- "Mulai jualan" checklist on the dashboard for new stores (incl. notification setup).
- Order detail: resend the invoice for the current status, re-check status with the
  gateway (pending) or distributor (processing).
- Admin "Editorial" theme (default): Inter + Unbounded bundled, pill controls,
  dashboard as a headline sentence, KPI row, daily bar chart and "Perlu ditangani" block.
- Storefront theme "Editorial" (default, ships in `resources/themes`): slider hero,
  trending picture cards, game tiles with type filter, light restyle of the other pages.
- SEO: `sitemap.xml`, `robots.txt` (both subfolder-aware), canonical and
  Open Graph tags (game and article images).

## Before the first public release

- [ ] **Live verification** of every adapter with real/sandbox accounts:
      Digiflazz, VIP Reseller (order/status), VCGamers, Midtrans,
      Winpay, Fonnte, SMTP. Midtrans and Xendit were tried in their sandboxes; the
      others mostly against faked HTTP.
- [ ] Install test on real shared hosting (cPanel, Apache `.htaccess`, MySQL,
      file permissions, cron).
- [x] Rate limits on nickname check, checkout, tracking, search and logins.
- [x] Security pass: admin audit log, redact provider logs, review webhook
      verification (all signed gateways verify with `hash_equals` /
      `openssl_verify`; webhooks are throttled).
- [x] All front-end assets bundled locally (no CDN). Unicons replaced by a
      `uil-*` shim on Font Awesome Free (Unicons' licence forbids
      redistribution).
- [ ] Before upgrading to Laravel 13 (branch `upgrade/laravel-13`, ready):
      PHP 8.3+ becomes the minimum.
- [x] CI, issue and pull request templates.

## Next

- Distributors: TapaGameStore (needs API docs), MLBB region check tool, UI to
  merge/split products across distributors and set supplier priority.
- Payments: DOKU, Duitku. (DOKU is already shown as "Segera" in the admin, the
  installer and on the Studio landing page: `ProviderRegistry::COMING_SOON`.)
- More homepage sections: testimonials, latest transactions, membership
  tiers, payment logos, buttons/CTA; page sections for static pages.
- Updates: the zip updater is done (admin → Sistem → Pembaruan, see
  `docs/UPDATES.md`; the store never checks for versions itself). Still open:
  a database backup before applying, and a real-hosting test of a big update.
- Admin polish: empty states.
- Backup/restore and data export.
- English UI (translations), so stores outside Indonesia can use it.
- Rename table `option` to `settings`.
