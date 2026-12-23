# Contributing to Isiplay

Thanks for helping! Bug reports, adapters for new distributors/payment
gateways, and translations are especially welcome.

## Setup

See "Dari source (development)" in the [README](README.md). Run `php artisan test` before
sending a pull request; every change to money, orders or webhooks needs a test.
Format PHP with `vendor/bin/pint`.

Send pull requests to the `dev` branch; `main` holds what is released.

## Adding a distributor or payment gateway

1. Create a folder under `app/Integrations/Distributor/<Name>` or
   `app/Integrations/Payment/<Name>`.
2. Implement `DistributorProvider` / `PaymentGateway` (extending
   `BaseDistributor` / `BaseGateway` saves boilerplate). Declare credentials
   with `CredentialField`; they're stored encrypted and the admin form is
   generated from them.
3. Register the class in `ProviderRegistry::$providers`.
4. Webhooks arrive at `/webhooks/payment/{key}` or
   `/webhooks/distributor/{key}`. **Always verify the signature** in the
   adapter, and override `webhookResponse()` if the provider expects a
   specific reply.
5. Add a test with `Http::fake()` covering order, status, and webhook
   (valid and forged signature). See `tests/Feature/Integrations`.

## Rules that keep money safe

- `orders.status` only changes through `OrderStateMachine`.
- `customers.balance` / `coin` only change through `WalletService` (always
  with a ledger row).
- An order moves to `processing` **before** the distributor is called; an
  unknown result (timeout) is never resent automatically.
- Service-owned fields (status, balance) are never in `$fillable`.
- Money is `decimal(15,2)`; display with `rupiah()`.
- Store file paths relative to the disk, never as absolute URLs.

## Conventions

- Admin/storefront copy is Indonesian. Keep strings short and plain.
- Admin colours come from CSS variables in `public/assets/admin/admin.css`;
  don't hard-code colours in new rules.
- Admin icons are Lucide SVGs in `resources/icons/lucide/`, used with
  `lucide('name')`. No icon CDNs.
- No build step: CSS/JS are plain files under `public/`.

## Homepage sections

A homepage section is plain data in setting `home.sections`, rendered by
`resources/views/store/home/{type}.blade.php`. To add a type, add it to
`App\Support\HomeSections::TYPES` (label, icon, fields with defaults),
validate its fields in `fromRequest()`, add the store view, and add the
fields to `resources/views/admin/home/section.blade.php`. Never store HTML:
text is Markdown rendered with `html_input => escape`.
