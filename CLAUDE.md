# Isiplay (v2 — standalone, open source)

Self-hosted game top-up store: satu install = satu toko. Proyek berdiri
sendiri (MIT, open source) — **tidak ada** ketergantungan ke layanan,
API, CDN, atau repo lain. Jangan menambah phone-home / license check / asset
dari domain milik pihak tertentu.

- Dokumen: `README.md`, `docs/ARCHITECTURE.md` (struktur, alur order,
  section beranda, installer), `docs/ROADMAP.md` (status & backlog — update saat fitur
  selesai), `CONTRIBUTING.md`, `SECURITY.md`.
- Laravel 12, PHP ^8.2. Test: `php artisan test` (SQLite in-memory).
- Hanya kode yang boleh dirilis di bawah MIT: jangan menyalin source dari
  produk lain. Beranda memakai Section Builder milik Isiplay sendiri.

## Struktur

- `app/Domain/*` — logika bisnis tanpa HTTP:
  - `Ordering/OrderStateMachine` — satu-satunya jalan ubah `orders.status`
    (lock + log, idempotent). State di `OrderStatus`.
  - `Pricing/PricingEngine` — harga jual dari `price_rules`
    (product > game > category > global; rule per membership level menang).
  - `Catalog/SupplierSelector` — urutan supplier per produk (priority/cheapest).
  - `Wallet/WalletService` — satu-satunya penulis `customers.balance|coin`,
    selalu lewat ledger `wallet_transactions`.
- `app/Integrations/*` — adapter provider pihak ketiga.
  `Distributor/DistributorProvider`, `Payment/PaymentGateway`, registry di
  `ProviderRegistry`. Credential di tabel `integrations` (cast `encrypted:array`).
  Adapter baru: implement interface + daftarkan di `ProviderRegistry::$providers`.
  Notifikasi: Fonnte, Gmail (turunan SMTP, host terisi; cukup alamat + App
  Password), SMTP. `CredentialField` punya `help` (teks di bawah input).
  Payment: Midtrans (Core API per channel + `snap` halaman Midtrans),
  Xendit (Payments API v3; webhook = token tetap `X-CALLBACK-TOKEN`), Winpay (SNAP, tanda tangan RSA; private key
  merchant bertipe field `secret_text`), transfer manual, saldo. Gateway yang
  butuh jawaban webhook khusus meng-override `webhookResponse()`. Provider yang
  baru diumumkan (badge "Segera", mis. DOKU): `ProviderRegistry::COMING_SOON`.
- Alur order: `Domain/Ordering/CheckoutService` → `Domain/Payment/PaymentService`
  → `Domain/Fulfilment/FulfilmentService`. Order dipindah ke `processing`
  SEBELUM distributor dipanggil; hasil tak diketahui (timeout) tidak pernah
  dikirim ulang otomatis. Job `FulfilOrder` sengaja `tries = 1`.
- `Domain/Catalog/CatalogImporter` — import/sync katalog distributor. Bertahap:
  `begin()` mengunduh price list sekali ke cache, `step()` menulis satu batch
  (25 item); `import()` menjalankan keduanya sekaligus untuk scheduler/queue.
  Layar "Tambah dari Distributor" memanggil `step()` per request + progress bar.
- `app/Support/Install/*` + `Http/Controllers/Install` — wizard `/install`
  (aktif sampai `storage/installed.lock` ada). Tidak ada lisensi/aktivasi.
- Storefront: `Http/Controllers/Store`, view `resources/views/store`. Tampilan
  = port tema "legacy" Isiplay lama (lihat "Tema toko"). Upload user di disk
  `uploads` (= `public/uploads`).
- Etalase (CMS game): `Admin/GameController` + `resources/views/admin/games`.
  Game ditarik dari distributor per nama brand (`games/source`) atau dibuat
  sendiri (tipe `service`, item manual); satu daftar, beda `games.type`.
  Edit item langsung di baris lewat JSON (`POST admin/products/{id}`), aksi
  massal (`products/bulk`), POS (`games/{game}/pos`, order `source = pos`).
  Harga kustom / profit per item = `price_rules` scope `product`
  (`fixed` | `percent` | `flat`); `products.discount_price` = harga coret.
  Tombol Re-sync di halaman game (`games/{game}/sync` + `/step`) memakai
  `CatalogImporter` untuk game itu saja; waktunya dari `last_synced_at`.
- Artikel: model `Post` (Markdown, gambar, kategori, tanggal terbit — bisa
  dijadwalkan), admin `Admin/PostController`, toko `/artikel` dan
  `/artikel/{slug}`; tiga artikel terbaru tampil di beranda.
- Jadwal: `routes/console.php` (`isiplay:orders-tick`, `isiplay:catalog-sync`,
  antrian). Satu cron `schedule:run` menjalankan semuanya.
- Order punya `type`: `purchase` (game, lewat distributor), `topup`,
  `membership` (dua terakhir diselesaikan `Domain/Account/AccountOrderService`).
  Reward (total belanja, naik level, coin, komisi) di `Domain/Rewards/RewardService`.
- Notifikasi: `Domain/Notification/Notifier` + provider di
  `app/Integrations/Notification`; template default di `config/isiplay.php`.
- Peran admin: `RequireRole` di `routes/web.php` (staf: pesanan & pelanggan).
- Paket rilis: `php artisan isiplay:build` → dua zip di `build/`:
  `isiplay-{versi}.zip` (instalasi, + `.env` segar) dan
  `isiplay-{versi}-update.zip` (kode saja, termasuk `config/` dan
  `bootstrap/app.php`; `BuildPackage::inUpdate()`: tanpa file milik toko/
  hosting = `Updater::PROTECTED` + `.env.example` kecuali
  `storage/version.json`, dan tanpa dokumen `BuildPackage::INSTALL_ONLY`). Keduanya berisi `isiplay-release.json`
  (`type` install|update, versi, min PHP, `--min-from`, daftar file dihapus
  dari `--since=<tag rilis sebelumnya>`); updater menolak `type: install`.
  Naikkan `config/isiplay.php` → `version` dulu.
- Pembaruan: `App\Support\Updates\Updater` + `Admin/UpdateController`
  (admin → Sistem → Pembaruan, owner + password). Zip diupload per 512 KB (di bawah batas default Nginx 1 MB), dicek,
  file yang diganti dicadangkan, lalu disalin; `migrate` di request berikutnya.
  Tidak pernah menyentuh `Updater::PROTECTED` (.env, `.htaccess` dan
  `public/.htaccess` — milik hosting, cPanel menulis versi PHP ke situ —,
  storage/, public/uploads/, themes/, addons/). Perubahan `.htaccess` →
  tulis di changelog. "Cek pembaruan" hanya link ke `Updater::UPDATE_URL`
  (https://isiplay.dev, ditulis di kode)/update?from={versi} — toko tidak pernah memanggil server itu. Panduan
  `docs/UPDATES.md`.
- Log: admin → Sistem → Log Sistem (`Admin/LogController`, owner) membaca
  `storage/logs`; `isiplay:logs-prune` (harian, juga dari WebCron) memangkas
  file > 5 MB ke 1 MB terbaru dan menghapus log harian > 14 hari
  (`Support/Logs/LogFiles`). Pembayaran gagal mencatat jawaban mentah
  provider (`BaseGateway::lastExchange()`: request dan response mentah, apa adanya — tanpa tafsiran).
- `app/Support/Settings` + helper `setting()` — tabel `option`, key selalu
  bertitik (`store.name`); baris tanpa titik sisa install lama, tidak dimuat.
- Beranda = section (`App\Support\HomeSections`, setting `home.sections`),
  diatur di admin → Tampilan → Beranda (`Admin/HomeSectionController`, view
  `admin/home`). Tiap tipe dirender `store/home/{type}.blade.php`. Section
  hanya data — jangan pernah menyimpan HTML mentah; teks = Markdown di-escape.
- Cron opsional: `App\Support\WebCron` + middleware
  `RunWebCron` menjalankan tugas terjadwal dari kunjungan web selama
  `storage/cron-heartbeat` (disentuh tiap `schedule:run`) tidak segar.
  URL cron `/cron/{token}` (`CronController`, token di setting `cron.token`,
  bisa diganti di Pengaturan) untuk layanan cron online; tanpa sesi/CSRF,
  kerja dijalankan setelah respons dan ikut menyentuh heartbeat.
- Tema: `App\Support\Themes\ThemeManager`, folder `themes/{slug}/theme.json`
  (+ `views/` yang mengganti view `store.*` lewat `ThemeViewFinder`, `assets/`
  via route `theme.asset`). Setting `theme.active`, default `editorial`
  (`ThemeManager::DEFAULT_ACTIVE`); `legacy` = view bawaan dan cadangan.
  Tema bawaan (ikut rilis, tak bisa dihapus/ditimpa upload) ada di
  `resources/themes/` — Editorial mengganti layout, beranda + section, dan
  game card; halaman lain tetap markup Legacy yang di-restyle
  `resources/themes/editorial/assets/css/editorial.css` (variabel warna Legacy
  ikut di-reset, jadi warna Tampilan Toko tidak berlaku di tema ini). Panduan `docs/THEMES.md`, contoh `docs/examples/theme-starter`.
- Add-on: `App\Support\Addons\AddonManager`, folder `addons/{slug}/addon.json`
  (service provider + PSR-4). Daftar aktif di `storage/addons.json`, bukan DB.
  Titik sambung: `App\Support\Addons\Hooks` (menu admin, tipe section
  beranda via `HomeSections::types()`, slot layout). `ISIPLAY_SAFE_MODE`
  melewati semua add-on. Panduan `docs/ADDONS.md`.
- Upload zip tema/add-on: `Support/Packages/PackageArchive` (allow-list file,
  cek path/symlink). Hanya owner + konfirmasi password;
  `ISIPLAY_PACKAGE_UPLOAD=false` mematikannya.
- Log aktivitas admin: middleware `LogAdminActivity` → tabel `admin_activity`.
  Credential provider di-mask oleh `App\Support\Redactor` (order log, pesan
  tes koneksi, `laravel.log` lewat tap `App\Logging\RedactSecrets`).
- Install tanpa terminal: zip rilis berisi `vendor/`; ekstrak ke `public_html`
  (atau subfolder), `.htaccess` root mengarahkan semua request ke `public/`.
- Admin panel: `/admin` (guard `web`, model `User`, role owner|admin|staff).
  Pembeli: guard `customer` (model `Customer`).
- Tema admin: setting `admin.theme` → `<html data-theme>` (default `editorial`:
  tinta hitam di putih, tombol pill, font Inter + Unbounded dibundel di
  `public/vendor/editorial-fonts/`, satu blok warna `--block` per layar). Komponen
  dashboard (`.dash-*`, `.bars`, `.attention`, `.rank`) hanya memakai variabel,
  jadi jalan di semua tema. Variabel warnanya di
  `public/assets/admin/admin.css` (jangan tulis warna langsung di rule baru),
  daftar untuk pemilih di `config/isiplay.php` → `admin_themes`.
- `public/assets/admin/admin.js`: `buildPager()` dan `<table data-datatable>`
  (urut lewat `th[data-sort]` atau `data-sort-all`, `td[data-value]` untuk
  tanggal/angka, kotak cari mulai 6 baris, halaman). Semua tabel admin yang
  datanya lengkap di halaman memakai ini. Daftar paginasi server memakai
  `admin.partials.pager` + `?q=` + header `admin.partials.sort-th` dengan
  trait `Admin\Concerns\SortsTable` (kolom whitelist).
- Dashboard = performa toko per periode (`?range=today|7d|30d|90d`): omzet =
  `price*quantity - discount` pesanan sukses, tanpa biaya pembayaran.
- Ikon admin: Lucide, file SVG di `resources/icons/lucide/` (ikut dikemas,
  tanpa CDN), dipakai lewat helper `lucide('nama')`. Ikon baru: tambahkan
  file SVG-nya dari paket `lucide-static`.
- Asset statis admin di `public/assets/admin/` — **jangan** buat folder
  `public/admin` (bentrok dengan route `/admin`).

## Tema toko (legacy)

- Layout `store/layouts/app.blade.php`; semua halaman toko mengisi section
  `legacy`. Area member memakai kerangka `store/account/shell` (section
  `member`), halaman login/daftar/reset `store/auth/shell` (section `form`).
  Kartu metode bayar bersama: `store/partials/payment-cards`
  (`window.payCards`).
- `public/assets/store/legacy/css/theme-*.css` + `isiplay.css` = stylesheet
  dasar tema; tambahan/override Isiplay taruh di `store.css` di folder yang
  sama (lebih mudah dirawat daripada mengedit file dasar).
- Warna tema = CSS variable dari route `store.theme_css` (`Support/StoreTheme`,
  setting `theme.colors`, `theme.background`); slider beranda = setting
  `store.sliders`. Diatur di admin → Tampilan Toko (tanpa preset warna).
- Beranda: slider → section dari `HomeSections` (default: Favourite →
  Trending → All Item dengan filter `games.type` → Artikel).
- CSS dasar toko: `public/vendor/bootstrap/bootstrap.css` (Bootstrap 5.1.3)
  + `public/assets/store/legacy/css/base.css`, lalu `theme-*.css`.
- Markup default bertingkat: setting `pricing.tiers` (preset di
  `config/isiplay.php` → `markup_tiers`), aktif untuk install baru.

## Aset pihak ketiga

- Library dibundel di `public/vendor/` (Bootstrap, jQuery, Slick, Font
  Awesome Free, font Poppins) beserta file LICENSE-nya — **tidak ada** CDN.
  Ikon `uil uil-*` (nama Unicons) digambar oleh `public/vendor/uil-shim/uil.css`
  memakai font Font Awesome; Unicons sendiri tidak dibundel (lisensinya
  melarang redistribusi). Ikon `uil-*` baru: tambahkan pemetaannya di shim.

## Konvensi

- Uang: `decimal(15,2)`, tampilkan via `rupiah()`.
- Path file/gambar disimpan relatif ke disk, tidak pernah URL absolut.
- Field yang hanya boleh diubah service (status order, saldo) tidak masuk
  `$fillable`.
- UI admin berbahasa Indonesia.
- Database utama **MySQL/MariaDB** (target: shared hosting/cPanel). SQLite
  tetap didukung (test & toko kecil), jadi query harus jalan di keduanya —
  hindari fungsi SQL khusus satu engine.

## Dev lokal

```
composer install
cp .env.example .env            # lalu set: APP_ENV=local, APP_DEBUG=true
php artisan serve               # buka /install, pilih MySQL (database dibuat dulu)
php artisan isiplay:demo        # opsional: game & pembayaran contoh
```

Sesi & cache memakai driver `file` (wizard jalan sebelum database ada). Nama
cookie sesi dan prefix cache sengaja tetap, tidak diturunkan dari `APP_NAME`.
Test tidak pernah menyentuh `storage` asli (`isiplay.state_dir`).
Wizard tidak pernah menulis `.env`: `APP_KEY`, database, nama & URL toko
disimpan di `storage/install.json` (`Support/Install/SiteConfig`), dimuat
`Installer::bootEnvironment()` sebelum Laravel boot dan menang atas `.env`. Yang perlu bisa ditulis web
server cukup `storage/` dan `public/uploads/`.
