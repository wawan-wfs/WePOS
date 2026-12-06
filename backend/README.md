# WePOS Backend & Web App

Backend **Laravel 12** dan antarmuka kasir/backoffice **React 19 + Inertia v2** untuk WePOS.  
Lihat [`README.md` utama](../README.md) untuk panduan quick start lokal, serta [`docs/MOBILE_API_V1.md`](../docs/MOBILE_API_V1.md) dan [`docs/openapi.json`](../docs/openapi.json) untuk integrasi API mobile.

---

## Stack Teknologi

| Lapisan | Teknologi & Versi (`composer.json` / `package.json`) |
| --- | --- |
| Runtime PHP | `php ^8.2` |
| Framework & Auth | `laravel/framework ^12.0`, `spatie/laravel-permission ^6.24` |
| Bridge & Routing SPA | `inertiajs/inertia-laravel ^2.0`, `tightenco/ziggy ^2.6` |
| Frontend UI | `react ^19.2`, `@inertiajs/react ^2.3`, `tailwindcss ^4.0`, `lucide-react`, `qrcode` |
| Tooling & Quality | `typescript ^5.9`, `eslint ^9.39`, `prettier ^3.10`, `vite ^7.0`, `phpunit ^11.5`, `laravel/pint` |

---

## Struktur Direktori Utama

```text
backend/
├── app/
│   ├── Console/Commands/        # wepos:backup, wepos:daily-report, wepos:monitor-checkpoints
│   ├── Http/
│   │   ├── Controllers/         # Web & Inertia controllers (POS, Report, StockTransfer, Attendance, dll.)
│   │   ├── Controllers/Mobile/  # Mobile API v1 (/api/v1/*)
│   │   └── Middleware/          # RBAC, Inertia shared props (stores, counts, auth), mobile auth
│   ├── Models/                  # Eloquent models (Store, Order, Product, ProductChannelPrice, StockTransfer, StaffAttendance, ...)
│   ├── Observers/               # ActivityObserver untuk audit perubahan data
│   └── Services/                # OrderService, QrisGatewayService, BackupService, ActivityLogger, ...
├── database/
│   ├── migrations/              # Skema lengkap + indeks performa & tabel Phase 0–7
│   └── seeders/                 # DatabaseSeeder (roles, permissions, demo store & katalog)
├── resources/js/
│   ├── Components/              # UI primitives, POS CartPanel/Modals, charts, navigation
│   ├── Layouts/                 # AuthenticatedLayout (Outlet Switcher + Command Palette), SettingsLayout
│   ├── Pages/                   # Halaman Inertia (POS, Orders, Kitchen, Inventory, Reports/Consolidated, StockTransfers, Attendance, Settings)
│   ├── hooks/                   # usePosCart, useTheme, useMotion, useUtility
│   └── lib/                     # pricing, format, navigation, api
├── routes/
│   ├── web.php                  # Rute web Inertia, self-order, QRIS webhook/callback, ekspor CSV
│   ├── api.php                  # Rute /api/v1/* & /api/webhooks/qris/{provider}
│   └── console.php              # Jadwal scheduler Artisan
└── tests/Feature/               # Phase0–7, OpenApiContractTest, PagesSmokeTest, Mobile*Test, dll.
```

---

## Perintah Pengembangan

Jalankan seluruh perintah berikut dari direktori `backend/`:

| Perintah | Fungsi |
| --- | --- |
| `composer setup` | Install dependency Composer & npm, salin `.env`, generate key, migrate, dan build aset |
| `composer dev` | Menjalankan `php artisan serve`, `queue:listen`, dan `npm run dev` secara bersamaan |
| `npm run dev` | Server pengembangan Vite dengan HMR |
| `npm run typecheck` | Pemeriksaan tipe TypeScript (`tsc --noEmit`) |
| `npm run lint` | Pemeriksaan kode frontend (`eslint resources/js`) |
| `npm run format` | Format kode TS/TSX/CSS dengan Prettier |
| `npm run build` | Build aset produksi Vite ke `public/build/` (wajib sebelum menjalankan tes Inertia) |

---

## Konfigurasi Lingkungan (`.env`)

Salin `.env.example` ke `.env`. Beberapa variabel penting:

- `APP_ENV=local|production` dan `APP_DEBUG=true|false`
- `APP_DEMO=true|false` — menampilkan tombol akun demo satu-klik di halaman login (wajib `false` di produksi)
- `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`
- `DB_CONNECTION=sqlite` (default lokal; mendukung pula MySQL/PostgreSQL sesuai konfigurasi Laravel)
- `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`
- `QRIS_WEBHOOK_SECRET` — fallback secret untuk verifikasi webhook QRIS bila belum diatur di pengaturan toko (`Pengaturan → Informasi Toko`)

---

## Mobile API v1 & Webhook

Seluruh endpoint API mobile berada di bawah prefix `/api/v1` (lihat rincian payload & status di [`docs/MOBILE_API_V1.md`](../docs/MOBILE_API_V1.md) dan [`docs/openapi.json`](../docs/openapi.json)):

- **Autentikasi**: `POST /auth/login`, `GET /auth/user`, `POST /auth/logout` (token SHA-256 berlaku 12 jam, terikat toko).
- **Katalog & Pengaturan**: `GET /products`, `GET /categories`, `GET /store/settings` (mengirim pajak, pembulatan, *blind shift close*, QRIS provider, loyalitas, dan `delivery_channels`).
- **Transaksi, QRIS & Refund**: `POST /orders/checkout` (idempoten + dukungan `sales_channel`), `GET /orders`, `GET /orders/{id}`, `POST /orders/{id}/qris`, `GET /orders/{id}/qris/status`, `POST /orders/{id}/refund`.
- **Shift Kasir**: `GET /shift/current`, `POST /shift/open`, `POST /shift/close`, `POST /shift/cash-log`, `GET /shift/summary`.
- **Promo, Pelanggan & Absensi**: `GET /discounts`, `POST /discounts/validate`, `GET /customers`, `POST /customers`, `POST /attendance/pin`.
- **Webhook Pembayaran**: `POST /api/webhooks/qris/{provider}` (`manual`, `midtrans`, `xendit`, `duitku`).

> Kesesuaian rute `/api/v1/*` dengan `docs/openapi.json` diverifikasi secara otomatis oleh `OpenApiContractTest`.

---

## Artisan Commands & Scheduler

Scheduler di [`routes/console.php`](routes/console.php) menjadwalkan tugas berikut:

| Perintah / Tugas | Jadwal | Keterangan |
| --- | --- | --- |
| `php artisan wepos:daily-report {--date=} {--store=}` | Harian `06:00` | Mengirim ringkasan penjualan harian (notifikasi dalam aplikasi & email owner bila aktif) |
| `php artisan wepos:backup {--keep=14}` | Harian `02:00` | Membuat arsip database SQLite + uploads dan memangkas arsip otomatis lama |
| `php artisan wepos:monitor-checkpoints {--minutes=5}` | Setiap 5 menit | Menandai checkpoint checkout/refund mobile yang tertahan agar dapat direkonsiliasi |
| `prune-mobile-tokens` | Harian | Menghapus token autentikasi mobile yang telah kedaluwarsa |

Untuk mengaktifkan scheduler di server produksi, tambahkan entri cron:

```cron
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## Pengujian

- Pastikan aset frontend sudah dibuild (`npm run build`) sebelum menjalankan tes agar halaman Inertia memiliki `public/build/manifest.json`.
- Secara default PHPUnit berjalan menggunakan **SQLite in-memory** (diatur di `phpunit.xml`). Tes khusus backup/restore menggunakan file SQLite terisolasi.

```bash
cd backend
npm run typecheck
npm run lint
npm run build
php artisan test
```

Suite pengujian utama di `tests/Feature/` meliputi:
- `OpenApiContractTest` — memastikan seluruh endpoint `/api/v1/*` sinkron dengan `docs/openapi.json`.
- `PagesSmokeTest` — memverifikasi seluruh halaman Inertia merender tanpa error skema/prop (termasuk `/reports/consolidated`, `/stock-transfers`, `/attendance`).
- `Phase0IntegrityTest` hingga `Phase7MultiOutletDeliveryTest` — regresi fitur inti, POS lanjutan, KDS/QRIS/Smart Promo, Multi-Outlet & Transfer Stok, hingga Absensi PIN & Komisi.
- `MobileApiTest`, `MobileCheckoutTest`, `MobileRefundTest`, `MobileShiftOrdersTest` — kontrak, idempotensi, shift, dan otorisasi API mobile.

---

## Backup & Deployment Produksi

- Fitur backup bawaan aplikasi ditujukan untuk database **SQLite** (beserta file upload). Jika menggunakan MySQL/PostgreSQL di produksi, gunakan utilitas backup mesin database masing-masing (`mysqldump`, `pg_dump`) dan selalu uji proses restore di salinan data sebelum diterapkan ke server aktif.
- Paket build produksi dapat dibuat secara manual lewat workflow GitHub Actions dengan opsi `build_package`. Paket mencakup kode backend, aset Vite terkompilasi, dependency runtime Composer, serta `.env.example` (tanpa `.env`, database, atau storage runner).

Langkah instalasi di server target:

1. Siapkan `.env` target terpisah dengan `HTTPS`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_DEMO=false`, konfigurasi database target, serta `APP_KEY` persisten.
2. Sambungkan direktori storage persisten dan pastikan hak tulis proses aplikasi tersedia pada:
   - `storage/app/public`
   - `storage/framework/cache/data`
   - `storage/framework/sessions`
   - `storage/framework/views`
   - `storage/logs`
   - `bootstrap/cache`
3. Arahkan document root web server ke folder `public/`, lalu jalankan `php artisan storage:link` dan `php artisan migrate --force`. **Jangan** menjalankan `db:seed` demo di produksi.
4. Verifikasi endpoint kesehatan `/up`, halaman login, hak akses kasir/owner, alur transaksi + webhook QRIS, serta jadwal cron scheduler/backup.
