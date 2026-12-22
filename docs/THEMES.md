# Building an Isiplay theme

A theme is a folder with a `theme.json`. Store owners install it from
**admin → Tampilan → Tema** (upload the zipped folder) or by copying the
folder into `themes/`. Anything a theme doesn't provide falls back to the
built-in Legacy theme, so a theme can be as small as one stylesheet.

Start from [`examples/theme-starter`](examples/theme-starter).

Isiplay ships two themes: **Editorial** (the default for new stores, in
`resources/themes/editorial`) and **Legacy** (the built-in views in
`resources/views/store`, also the fallback for every view a theme doesn't
replace). Shipped themes can't be deleted, and an upload can't reuse their
slug. Editorial is a good second example: it replaces the layout, the
homepage sections and the game card, and restyles the other pages with CSS.

## Layout

```
my-theme/
├── theme.json
├── views/            optional: replacements for storefront views
│   └── home/text.blade.php
├── assets/           optional: css, js, images, fonts
│   ├── css/theme.css
│   └── screenshot.png
└── README.md         optional
```

## theme.json

```json
{
    "name": "Neon",
    "slug": "neon",
    "version": "1.0.0",
    "author": "Your name",
    "url": "https://example.com",
    "description": "Shown in the admin theme list.",
    "requires": "2.0.0",
    "screenshot": "assets/screenshot.png",
    "styles": ["assets/css/theme.css"],
    "scripts": ["assets/js/theme.js"],
    "colors": { "background-primary": "#0f172a", "primary-color": "#38bdf8" }
}
```

| Key | |
|---|---|
| `name`, `slug` | Required. `slug` is the folder name: lowercase letters, digits and `-`, 2–40 characters, not `legacy`. |
| `version` | Shown in admin; also the cache-busting query of asset URLs, so bump it on every release. |
| `requires` | Minimum Isiplay version. Older stores can't activate the theme. |
| `styles`, `scripts` | Files in `assets/` added to every storefront page, after Isiplay's own CSS / JS. |
| `colors` | Colour variables (see `App\Support\StoreTheme::COLORS`) written to the store's colours when the theme is activated. The owner can still change them in Tampilan Toko. |
| `screenshot` | 16:9 image for the admin theme list. |

## Replacing views

`views/` mirrors `resources/views/store/`. A file there replaces the built-in
view with the same path while the theme is active:

| Theme file | Replaces |
|---|---|
| `views/layouts/app.blade.php` | the page layout (header, footer, CSS/JS) |
| `views/home.blade.php` | the homepage |
| `views/home/{type}.blade.php` | one homepage section type |
| `views/game.blade.php` | the game / checkout page |
| `views/partials/game-card.blade.php` | the game card used everywhere |

Copy the original from `resources/views/store/` and edit it: the variables
passed to each view are the same. Replace as little as you can; every view you
copy has to be kept up to date when Isiplay changes it.

Rules:

- Print data with `{{ }}`. Use `{!! !!}` only for HTML that Isiplay already
  made safe (Markdown rendered with `html_input => escape`, `lucide()` icons).
- Link assets with `theme_asset('img/logo.png')` (file in `assets/`).
- No external CDNs or tracking: bundle fonts and libraries in `assets/`.

## Packaging

Zip the folder (`neon/theme.json` at the top of the zip, or `theme.json`
directly). Allowed: `theme.json`, `views/**/*.blade.php`, files in `assets/`
with a web asset extension (css, js, images, fonts, json, mp4, webm),
README / LICENSE / CHANGELOG. Anything else (other PHP files, `.htaccess`,
dotfiles) makes the upload fail. Uploading a theme with an existing slug
updates it.

Blade views run PHP on the server, so only owners can upload themes, they
re-enter their password to do it, and a store can turn uploads off with
`ISIPLAY_PACKAGE_UPLOAD=false`.
