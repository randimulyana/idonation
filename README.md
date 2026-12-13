# IDonation — Laravel 13 + Midtrans Snap

Demo aplikasi donasi online dengan pembayaran **Midtrans Snap**. Proyek ini adalah hasil upgrade dari Laravel 6 ke **Laravel 13**, migrasi SDK `veritrans/veritrans-php` ke `midtrans/midtrans-php`, perbaikan alur pembayaran, dan containerisasi untuk deploy ke **Railway**.

## Stack

| Komponen | Versi |
| --- | --- |
| PHP | 8.3 |
| Laravel | 13.x |
| Midtrans SDK | `midtrans/midtrans-php` 2.6 |
| Database | MySQL 8 (Docker/Railway) atau SQLite (lokal) |
| Frontend | Blade + Bootstrap 5 via CDN (tanpa Node/Vite) |
| Web server | nginx + PHP-FPM (satu container, Supervisor) |

## Fitur

- Form donasi dengan validasi server-side dan pesan error berbahasa Indonesia.
- Pembuatan transaksi Snap dan popup pembayaran Midtrans.
- Tombol **Bayar** untuk donasi pending yang membuat ulang Snap token (token lama bisa kedaluwarsa).
- Webhook notifikasi dengan verifikasi `signature_key` SHA-512 dan pengecekan nominal.
- Status donasi: `pending`, `success`, `failed`, `expired`.
- Daftar donasi dengan pagination Bootstrap 5.
- Docker multi-stage: dependency di-build terpisah, image runtime hanya berisi PHP-FPM + nginx.
- Entrypoint otomatis: cache config/route/view, tunggu database, jalankan migrasi, lalu start server.

## Menjalankan lokal (tanpa Docker)

Prasyarat: PHP 8.3+ dengan ekstensi `pdo_sqlite`/`pdo_mysql`, Composer 2.

```bash
composer run setup
php artisan db:seed        # opsional: data contoh
php artisan serve
```

Buka `http://localhost:8000`. Isi `MIDTRANS_SERVER_KEY` dan `MIDTRANS_CLIENT_KEY` di `.env` (sandbox) agar tombol pembayaran aktif.

## Menjalankan dengan Docker

```bash
cp .env.example .env
php artisan key:generate                 # atau: openssl rand -base64 32
# isi MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY di .env

docker compose up --build
```

Buka `http://localhost:8080`. Compose menjalankan aplikasi + MySQL 8.4. Jika `APP_KEY` kosong, container membuat key sementara (sesi tidak stabil antar-restart), jadi sebaiknya isi `APP_KEY` di `.env`.

## Deploy ke Railway

1. Push repository ini ke GitHub.
2. Di Railway: **New Project → Deploy from GitHub repo**, pilih repo ini. Railway membaca `railway.json` dan memakai `Dockerfile`.
3. Tambahkan database: **New → Database → MySQL** (service biasanya bernama `MySQL`).
4. Buka service aplikasi → **Variables** → **Raw Editor**, lalu isi:

```env
APP_NAME=IDonation
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:GANTI_DENGAN_KEY_ANDA
APP_URL=https://DOMAIN_RAILWAY_ANDA
APP_TIMEZONE=Asia/Jakarta

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

SESSION_DRIVER=cookie
CACHE_STORE=file
QUEUE_CONNECTION=sync

MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxx
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true

RUN_MIGRATIONS=true
```

Buat `APP_KEY` dengan `php artisan key:generate --show` di lokal.

5. **Settings → Networking → Generate Domain**, lalu sesuaikan `APP_URL` dengan domain tersebut.
6. Di dashboard Midtrans (sandbox): **Settings → Payment Notification URL** → `https://DOMAIN_RAILWAY_ANDA/api/midtrans/notification`.
7. Deploy ulang. Entrypoint akan menunggu MySQL, menjalankan migrasi, lalu menyalakan nginx + PHP-FPM. Healthcheck Railway memakai `/up`.
8. Uji pembayaran memakai **Simulator** di dashboard sandbox Midtrans.

### Catatan Railway Free

- Free plan memberi kredit **$5/bulan**, service tidur setelah 5–10 menit tanpa aktivitas, dan bangun saat ada request.
- Cold start bisa membuat notifikasi Midtrans terlambat. Midtrans melakukan retry, tetapi untuk pembayaran nyata gunakan paket **Hobby ($5/bulan)** agar selalu aktif.
- Database single-node dan volume 0.5 GB sudah cukup untuk demo.

## Variabel environment penting

| Variabel | Keterangan |
| --- | --- |
| `APP_KEY` | Wajib di produksi. Tanpa ini container membuat key sementara. |
| `APP_URL` | URL publik, dipakai untuk link dan redirect. |
| `DB_CONNECTION` | `sqlite` (lokal) atau `mysql` (Docker/Railway). |
| `DB_URL` | Opsional; bisa diisi URL MySQL Railway dan menimpa host/port/user/password. |
| `SESSION_DRIVER` | `cookie` agar tidak butuh tabel session. |
| `CACHE_STORE` | `file` untuk demo; gunakan Redis bila perlu. |
| `QUEUE_CONNECTION` | `sync` karena aplikasi tidak memakai worker. |
| `MIDTRANS_SERVER_KEY` | Rahasia, hanya dipakai di server untuk Snap dan verifikasi signature. |
| `MIDTRANS_CLIENT_KEY` | Publik, dipakai `snap.js` di browser. |
| `MIDTRANS_IS_PRODUCTION` | `false` untuk sandbox, `true` untuk produksi. |
| `RUN_MIGRATIONS` | Default `true`; set `false` jika migrasi dijalankan terpisah. |

Nama lama `MIDTRANS_SERVERKEY` dan `MIDTRANS_CLIENTKEY` masih diterima sebagai fallback.

## Alur pembayaran

```text
Form donasi
  └─ POST /api/donation
       ├─ validasi input
       ├─ simpan donasi (status: pending, order_id: DON-<ULID>)
       └─ minta Snap token ke Midtrans → simpan token

snap.pay(token) di browser
  └─ Midtrans memproses pembayaran

Midtrans
  └─ POST /api/midtrans/notification
       ├─ verifikasi signature_key (SHA-512)
       ├─ cocokkan order_id dan gross_amount
       └─ update status: success / failed / expired / pending
```

`order_id` memakai ULID dengan prefix `DON-` dan disimpan unik per donasi. Saat token di-refresh untuk donasi yang masih pending, `order_id` yang sama dipakai ulang agar notifikasi dari token lama tetap cocok.

Webhook berada di grup `api` sehingga tidak terkena CSRF/origin protection, tetapi keasliannya diverifikasi lewat signature Midtrans.

## Pengujian

```bash
php artisan test
vendor/bin/pint --dirty
```

Test mencakup: validasi form, pembuatan donasi + token, kegagalan gateway, refresh token, signature webhook, nominal tidak cocok, dan transisi status.

## Struktur penting

```text
app/
  Http/Controllers/DonationController.php   # index, form, store, refresh token, webhook
  Http/Requests/StoreDonationRequest.php    # validasi + pesan Indonesia
  Models/Donation.php                       # status, tipe, badge, cast nominal
  Services/MidtransGateway.php              # Snap token + verifikasi signature
routes/
  web.php                                   # halaman
  api.php                                   # API donasi + webhook Midtrans
resources/views/
  layouts/app.blade.php
  welcome.blade.php                         # daftar donasi
  donation.blade.php                        # form donasi
Dockerfile
docker/                                     # nginx, supervisor, php.ini, entrypoint
docker-compose.yml
railway.json
```

## Perbaikan dari versi sebelumnya

- Upgrade Laravel 6 → 13 dan PHP 7.2 → 8.3.
- Ganti SDK usang `veritrans/veritrans-php` (rusak di PHP 8) dengan `midtrans/midtrans-php`.
- Tambah validasi input dan ubah nominal menjadi integer Rupiah.
- Verifikasi signature webhook dan cocokkan nominal donasi.
- Hapus panggilan HTTP Midtrans dari dalam transaksi database.
- Hapus donasi jika pembuatan Snap token gagal agar tidak ada data menggantung.
- Gunakan `order_id` unik ber-prefix `DON-` (ULID) agar webhook tidak tertukar antar donasi.
- Tambah endpoint refresh Snap token untuk donasi pending dengan `order_id` yang sama.
- Perbaiki penanganan error di frontend (validasi, alert, tombol loading).
- Ganti `$guarded = []` dengan `$fillable` eksplisit.
- Pagination Bootstrap 5 dan timezone `Asia/Jakarta`.

---

Awalnya merupakan materi kelas [Implementasi Payment Gateway Indonesia Menggunakan Laravel](https://www.codepolitan.com/course/intro/payment-gateway-laravel).
