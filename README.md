# Isiplay: script website top up game gratis dan open source

**Buat website top up game milikmu sendiri.** Pasang Isiplay di hostingmu,
hubungkan distributor dan payment gateway dari akunmu sendiri, lalu kelola toko
lewat admin panel bawaan. Satu instalasi = satu toko. Bukan SaaS dan tanpa
perantara: API key, uang, dan data pelanggan tetap milikmu.

> Status: **v2 beta**. Alur utamanya sudah jalan dari awal sampai akhir.
> Midtrans dan Xendit sudah dicoba dengan akun sandbox; sebagian besar adapter
> lain baru diuji dengan HTTP tiruan. Coba dulu satu pesanan kecil sungguhan
> sebelum membuka toko. Lihat [docs/ROADMAP.md](docs/ROADMAP.md).

Unduhan, changelog, dan panduan pemakaian: [isiplay.dev](https://isiplay.dev).

## Fitur

- **Halaman toko**: katalog game, checkout dengan cek ID akun, halaman
  pembayaran (QR / VA / transfer manual / saldo), lacak pesanan, daftar harga,
  artikel, halaman statis, dan area member (isi saldo, level membership, link
  afiliasi, coin).
- **Admin panel**: dashboard, pesanan, pelanggan, katalog ("Etalase") yang bisa
  diedit langsung dan massal, POS, aturan harga dan markup bertingkat, artikel,
  warna tema toko, template notifikasi, dan role staf.
- **Distributor**: Digiflazz, VCGamers, dan proses manual. Satu produk bisa
  punya beberapa distributor, dengan fallback otomatis.
- **Pembayaran**: Midtrans (Core API + Snap), Xendit, Winpay (SNAP BI), transfer
  bank manual, dan saldo.
- **Notifikasi**: WhatsApp (Fonnte) dan email (SMTP), template bisa diedit.
- **Editor homepage**: tambah, urutkan, dan sembunyikan section (favorit,
  trending, semua game, grid game per tipe, banner, teks, FAQ, artikel terbaru).
- **Pasang tanpa terminal**: ekstrak zip ke `public_html`, buka domain, ikuti
  wizard. Tanpa command line, tanpa Composer. Dibuat untuk MySQL/MariaDB di
  shared hosting biasa.
- **Tema dan add-on**: pasang dari zip di admin. Tema bisa mengubah gaya toko
  atau mengganti view halaman toko mana pun; add-on adalah service provider
  Laravel dengan hook ke menu admin, section homepage, dan layout.
- **Jalan tanpa cron**: tugas terjadwal (cek pembayaran, status pesanan, sync
  katalog) berjalan dari kunjungan ke toko sampai kamu menambahkan satu baris
  cron.

Tampilan admin dan toko berbahasa Indonesia.

## Kebutuhan server

- PHP 8.2+ dengan `pdo_mysql`, `gd` atau `imagick`, serta `openssl`,
  `mbstring`, `curl`, `fileinfo`, `bcmath`, `zip`, `ctype`, `json`, `tokenizer`,
  `xml` (diperiksa oleh installer)
- MySQL 5.7+ atau MariaDB 10.3+ (SQLite hanya untuk test dan development lokal)
- Apache dengan `mod_rewrite` (LiteSpeed juga bisa) untuk cara pasang
  ekstrak-langsung-jalan; di Nginx arahkan domain ke `public/`
- Composer hanya bila memasang dari source
- Cron disarankan, tapi tidak wajib

## Cara pasang

### Dari zip rilis (hosting)

1. Buat database MySQL kosong beserta user-nya di panel hosting.
2. Unduh `isiplay-<versi>.zip` dari [isiplay.dev](https://isiplay.dev/update),
   upload ke `public_html` (atau subfolder), lalu ekstrak di sana. File
   `.htaccess` di root mengarahkan semua request ke `public/` dan menjaga file
   lainnya tetap privat.
3. Buka domainmu dan ikuti wizard: cek server → database → toko & akun owner →
   distributor → pembayaran → selesai. Hanya `storage/` dan `public/uploads/`
   yang perlu bisa ditulis oleh web server; `.env` tidak pernah perlu (wizard
   menyimpan pengaturannya, termasuk `APP_KEY`, di `storage/install.json`).
4. Disarankan: tambahkan baris cron yang tampil di akhir wizard (dan di
   dashboard admin sampai cron berjalan):
   ```
   * * * * * cd /path/to/isiplay && php artisan schedule:run >> /dev/null 2>&1
   ```
   Sebelum itu, toko menjalankan tugas yang sama dari kunjungan pengunjung.

Di Nginx, atau kalau kamu bisa memilih document root, arahkan domain ke folder
`public/`.

### Dari source (development)

```bash
git clone https://github.com/ilhamzect/isiplay.git && cd isiplay
composer install
cp .env.example .env
# isi APP_ENV=local, APP_DEBUG=true
mysql -e "CREATE DATABASE isiplay"   # atau buat di phpMyAdmin / panel hosting
php artisan serve           # buka http://127.0.0.1:8000/install, pilih MySQL
php artisan isiplay:demo    # opsional: contoh game dan metode pembayaran
```

Jalankan test dengan `php artisan test` (SQLite di memori; tidak pernah
menyentuh `.env` atau `storage/`).

Buat rilis dengan `php artisan isiplay:build`. Hasilnya dua zip di `build/`:
`isiplay-<versi>.zip` (installer, untuk toko baru) dan
`isiplay-<versi>-update.zip` (kode aplikasi saja, untuk admin → Sistem →
Pembaruan). Lihat [docs/UPDATES.md](docs/UPDATES.md).

## Dokumentasi

Dokumen untuk developer (sebagian besar berbahasa Inggris):

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): susunan kode, alur pesanan,
  adapter, section homepage, installer
- [docs/THEMES.md](docs/THEMES.md) dan [docs/ADDONS.md](docs/ADDONS.md): membuat
  tema dan add-on
- [docs/ROADMAP.md](docs/ROADMAP.md): yang sudah selesai dan yang berikutnya
- [CONTRIBUTING.md](CONTRIBUTING.md): cara menambah adapter distributor atau
  pembayaran, dan aturan penulisan kode

## Masukan

Bug dan ide: buka [issue](https://github.com/ilhamzect/isiplay/issues).
Masalah keamanan: lihat [SECURITY.md](SECURITY.md), jangan lewat issue publik.

## Lisensi

[MIT](LICENSE). Aset pihak ketiga yang disertakan tetap memakai lisensinya
masing-masing (Font Awesome Free, Lucide, Bootstrap, jQuery, Slick, Poppins);
lihat file `LICENSE` di sebelahnya, di `public/vendor/` dan `resources/icons/`.
Logo pembayaran dan bank serta nama game adalah milik pemiliknya masing-masing
dan tidak menunjukkan kerja sama.
