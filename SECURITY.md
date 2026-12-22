# Security Policy

Isiplay handles payments and stores provider credentials, so please report
vulnerabilities privately. **Do not open a public issue.**

Use GitHub's **"Report a vulnerability"** button (Security → Advisories) on
this repository. Include the affected version, steps to reproduce, and impact.
You'll get an acknowledgement within a few days.

Areas of particular interest:

- payment and distributor webhook signature checks (`app/Integrations/*`)
- order state transitions / double fulfilment (`app/Domain/Ordering`)
- wallet balance changes (`app/Domain/Wallet`)
- the install wizard (`/install`) and anything reachable before install
- stored provider credentials (`integrations.credentials`, encrypted with `APP_KEY`)
- theme / add-on zip installation (`app/Support/Packages`, `themes/`, `addons/`)
  and the theme asset route

## Hardening a store

- Themes and add-ons run code on the server. Only the owner can install them,
  and must re-enter their password. To allow only folders copied by hand, set
  `ISIPLAY_PACKAGE_UPLOAD=false` in `.env`.
- If an add-on breaks the site, set `ISIPLAY_SAFE_MODE=true` in `.env`; no
  add-on is loaded until you remove it.
- Every admin change and login is in admin → Sistem → Log Aktivitas (owner
  only). Passwords and API keys are never written there or to `laravel.log`.
