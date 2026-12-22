# Updating Isiplay

Isiplay never checks for new versions by itself. The store owner downloads a
release zip and uploads it in **admin → Sistem → Pembaruan** (owner only).

## For store owners

1. Click **Cek pembaruan**. It opens the Isiplay update page in a new tab,
   with your version in the link (`/update?from=2.0.0`), and lists what changed
   since then. Your store sends nothing. The address (https://isiplay.dev) is
   fixed in `Updater::UPDATE_URL`; a later release changes it if it moves.
2. Download the **update** zip (for example `isiplay-2.1.0-update.zip`; the
   one without `-update` is the installer for a new store, and the updater
   refuses it). If the page says a
   version must be installed first, install the zips one by one, oldest first.
3. Back up the database from your hosting panel.
4. Upload the zip with your password. It is sent in 512 KB pieces, so the
   hosting's upload limit does not matter. The zip is checked, and a summary
   is shown. Nothing has changed yet.
5. Click **Pasang pembaruan**:
   - the store goes into maintenance mode for a few seconds;
   - every file that will be replaced or deleted is backed up to
     `storage/framework/updates/backup/`;
   - the new files are copied in;
   - files the release dropped are deleted, including old `vendor/` packages;
   - caches are cleared.

   If any step fails, the old files are put back.
6. The page reloads with the new code and runs the database migrations. The
   store then leaves maintenance mode.

**Rollback** puts back the files from the last update. It does not undo
database migrations.

The updater never touches `.env`, `storage/`, `public/uploads/`, `themes/`,
`addons/` or `bootstrap/cache/`.

When `ISIPLAY_PACKAGE_UPLOAD=false`, uploading is switched off. To update by
hand:

1. Copy the contents of the **update** zip over the install (it holds no
   store files, so nothing of the store gets overwritten).
2. Run `php artisan migrate --force`.

## For maintainers: making a release

1. Bump `config/isiplay.php` → `version`.
2. Commit.
3. Run:

   ```
   php artisan isiplay:build --since=v2.0.0
   ```

   This writes two zips to `build/`:
   - `isiplay-<v>.zip`: the installer for a new store. Everything, plus a
     fresh `.env` (no secrets; the wizard keeps its settings in
     `storage/install.json`).
   - `isiplay-<v>-update.zip`: app code only (including `config/`,
     `bootstrap/app.php`, `vendor/`). Nothing a store or its host owns is in
     it (`.env`, `.env.example`, `.htaccess`, `public/.htaccess`, `storage/`
     except `storage/version.json`, `bootstrap/cache/`, `public/uploads/`,
     `themes/`, `addons/`), nor the docs (`README.md`, `LICENSE`,
     `CONTRIBUTING.md`, `SECURITY.md`, `docs/`), so even unpacking it over a
     store by hand can't overwrite store files. The updater never replaces
     either `.htaccess` (cPanel writes the PHP version into the root one): if
     a release needs a change there, say so in its changelog.

   Options:
   - `--since` is the previous release's tag. Files deleted since then go into
     the zip's `isiplay-release.json` → `removed`, so stores delete them as
     well.
   - Add `--min-from=2.0.5` when a release can only be installed on top of
     2.0.5 or newer. For example, when a migration or file move needs that
     version first.

`isiplay-release.json` (at the top of the zip):

```json
{"type": "update", "version": "2.1.0", "min_php": "8.2", "min_from": null, "removed": ["app/Old.php"]}
```

`type` is `install` or `update`; the updater refuses `install`.

A zip without it still installs. The version is then read from
`config/isiplay.php`, and nothing is deleted except stale `vendor/` files.
