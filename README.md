# WePOS

**Sistem Point of Sale (POS) lengkap untuk restoran, kafe, dan retail.**
Dibangun dengan backend **Laravel 12**, antarmuka web modern **React 19 + Inertia v2 + Tailwind CSS v4**, serta aplikasi **Flutter Mobile (`wepos_mobile`)** yang mendukung operasional *offline-first* dan checkout idempoten.

![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white) ![React 19](https://img.shields.io/badge/React-19-61DAFB?style=flat-square&logo=react&logoColor=black) ![Inertia v2](https://img.shields.io/badge/Inertia-v2-9553E9?style=flat-square) ![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white) ![Flutter](https://img.shields.io/badge/Flutter-Mobile-02569B?style=flat-square&logo=flutter&logoColor=white) ![OpenAPI 3.1](https://img.shields.io/badge/OpenAPI-3.1-6BA539?style=flat-square&logo=openapiinitiative&logoColor=white)

---

## Ringkasan Fitur

### Kasir & Operasional POS

- **Katalog varian & modifier**: pilihan varian ukuran/jenis, opsi tambahan (*topping*, level pedas, dsb.) dengan validasi batas minimal/maksimal pilihan.
- **Scanner barcode & SKU**: pencarian instan serta pemindaian barcode/SKU produk maupun varian di layar kasir.
- **Open Bill & lantai restoran**: hold/park order, tambah item ke bill terbuka (*append order*), *Split Bill*, pindah meja (*move table*), serta denah meja & manajemen reservasi.
- **QR Self-Order**: menu mandiri pelanggan via tautan `/order/{store}` dan `/menu/{store}/{table}`.
- **Pembayaran fleksibel**: dukungan multi-metode (*split payment* tunai, kartu, transfer, QRIS), pembulatan kas otomatis, cetak struk web/thermal, dan bagikan ringkasan struk ke WhatsApp.

### Promo, Pembayaran Digital & Channel Delivery

- **Smart Promo**: kode voucher, diskon otomatis terjadwal (*Happy Hour* per hari/jam), **BOGO** (*Buy X Get Y*), dan paket *bundle*.
- **Dynamic QRIS Gateway**: mendukung provider `manual`, `midtrans`, `xendit`, dan `duitku` lengkap dengan pembuatan QR dinamis, polling status real-time, serta webhook `/api/webhooks/qris/{provider}` terverifikasi signature.
- **Multi-Channel Delivery (`GoFood`, `GrabFood`, `ShopeeFood`)**: pengaturan markup harga (%) per channel, override harga produk per channel, pratinjau harga otomatis di POS, serta pencatatan komisi platform pada order dan laporan laba rugi.

### Dapur & Inventori

- **Kitchen Display System (KDS)**: pemisahan antrean dapur multi-stasiun (`kitchen`, `bar`, `pastry`), indikator target SLA dapur, dan peringatan pesanan terlambat.
- **Bahan Baku & Resep (BOM)**: pemetaan resep bahan baku per produk/varian dengan pemotongan stok bahan otomatis saat transaksi dan pencatatan *waste*.
- **Stok & Pembelian**: HPP rata-rata tertimbang (*weighted average cost*), manajemen Supplier, Purchase Order (PO), Stock Opname, dan **Transfer Stok antar outlet**.

### Multi-Outlet, Keuangan & Tim

- **Multi-Outlet**: pembuatan cabang baru & pergantian outlet aktif langsung dari header (khusus *owner* dan staf dengan akses cabang).
- **Laporan & P&L**: ringkasan pendapatan, margin, COGS/HPP, biaya operasional, potongan komisi delivery, Pajak PPN/PB1 (inklusif/eksklusif + opsi pajak atas service charge), ekspor CSV, dan **Laporan Konsolidasi Multi-Outlet**.
- **Kontrol Shift & Keamanan**: *Blind Shift Close*, catatan kas masuk/keluar laci (*cash-in/cash-out*), **Supervisor PIN 6 digit** untuk otorisasi Void/Refund, **Absensi PIN staf & rekap komisi penjualan**, RBAC 6 role (`spatie/laravel-permission`), Activity Log audit, serta Backup & Restore SQLite.

### Aplikasi Kasir Mobile Offline-First (`wepos_mobile/`)

- Login berbasis token SHA-256 terikat origin server (`12 jam` masa berlaku).
- Manajemen shift (buka, tutup, kas masuk/keluar, *blind close* sesuai pengaturan toko).
- Cache katalog offline (varian, modifier, barcode), dukungan harga delivery channel, pelanggan & penukaran poin loyalitas, serta validasi voucher.
- Checkout idempoten dengan antrean offline (**Outbox**) yang aman dari duplikasi transaksi meski koneksi terputus, split payment, cetak Bluetooth SPP ESC/POS, absensi PIN, dan refund berdasarkan izin `can_refund`.

---

## Arsitektur Sistem

```mermaid
flowchart LR
    Web["Browser Web<br/>(React 19 + Inertia v2)"] -->|Sesi Web| Laravel["Backend Laravel 12"]
    Self["QR Self-Order<br/>(/order & /menu)"] -->|Order Publik| Laravel
    Mobile["WePOS Mobile<br/>(Flutter Offline-First)"] -->|Bearer Token + Idempotency Key<br/>/api/v1/*| Laravel
    QRIS["Gateway QRIS<br/>(Midtrans / Xendit / Duitku)"] -->|Webhook HMAC<br/>/api/webhooks/qris/*| Laravel

    Laravel --> DB[("Database<br/>SQLite / MySQL / PostgreSQL")]
    Laravel --> Store["Storage & Backup<br/>(Uploads, Logs, Arsip SQLite)"]
```

---

## Peta Repositori & Dokumentasi

| Komponen                | Lokasi                                                              | Deskripsi                                                                         |
| ----------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| Web & Backend API       | [`backend/`](backend/README.md)                                    | Aplikasi Laravel 12, UI React/Inertia, service order/stok, scheduler, dan PHPUnit |
| Aplikasi Mobile         | [`wepos_mobile/`](wepos_mobile/README.md)                          | Aplikasi kasir Flutter *offline-first* beserta widget & unit tests              |
| Panduan Mobile API v1   | [`docs/MOBILE_API_V1.md`](docs/MOBILE_API_V1.md)                   | Ringkasan endpoint `/api/v1`, mekanisme idempotensi, shift, QRIS, dan absensi   |
| Spesifikasi OpenAPI 3.1 | [`docs/openapi.json`](docs/openapi.json)                           | Skema kontrak API formal (dijaga otomatis oleh `OpenApiContractTest`)           |
| Peta Kode Repositori    | [`docs/REPO_MAP.md`](docs/REPO_MAP.md)                             | Gambaran struktur folder dan modul utama repositori                               |
| Checklist Rilis         | [`docs/RELEASE_CHECKLIST.md`](docs/RELEASE_CHECKLIST.md)           | Daftar pemeriksaan pra-rilis untuk web, API, dan mobile                           |
| Catatan Pemulihan       | [`docs/RECOVERY_PHASE1_PHASE2.md`](docs/RECOVERY_PHASE1_PHASE2.md) | Dokumentasi konteks pengembangan fase awal                                        |

---

## Quick Start Lokal

### Prasyarat

- **PHP `^8.2`** (disarankan PHP `8.4`) dengan ekstensi: `pdo_sqlite`, `mbstring`, `dom`, `fileinfo`, `zip`
- **Composer 2**
- **Node.js `20+`** dan `npm`
- **Flutter SDK** (opsional, khusus jika menjalankan/menguji `wepos_mobile/`)

### 1. Jalankan Web & Backend

<details open>
<summary><b>Linux / macOS (Bash)</b></summary>

```bash
cd backend
composer install
npm ci --legacy-peer-deps
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed        # HANYA untuk database demo lokal
php artisan storage:link
npm run build
php artisan serve
```

</details>

<details>
<summary><b>Windows (PowerShell)</b></summary>

```powershell
cd backend
composer install
npm ci --legacy-peer-deps
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite -Force
php artisan migrate
php artisan db:seed        # HANYA untuk database demo lokal
php artisan storage:link
npm run build
php artisan serve
```

</details>

Buka [http://localhost:8000](http://localhost:8000).
Untuk pengembangan dengan *hot reload* Vite dan *queue worker* sekaligus, jalankan dari `backend/`:

```bash
composer dev
```

### 2. Jalankan Aplikasi Mobile (Opsional)

Lihat panduan lengkap di [`wepos_mobile/README.md`](wepos_mobile/README.md):

```bash
cd wepos_mobile
flutter pub get
flutter run
```

Pada layar login, ketuk **Atur alamat server** dan gunakan `http://10.0.2.2:8000` (untuk emulator Android di mode debug) atau origin HTTPS server produksi tanpa akhiran `/api`.

---

## Akun Demo & Hak Akses

Jika menjalankan `php artisan db:seed`, database demo akan membuat toko contoh (**WePOS Demo Store**) beserta akun berikut (password semua akun: `password`):

| Role        | Email                  | Akses Utama                                                                    |
| ----------- | ---------------------- | ------------------------------------------------------------------------------ |
| `owner`   | `owner@wepos.test`   | Akses penuh seluruh modul, multi-outlet, laporan konsolidasi, karyawan, backup |
| `manager` | `manager@wepos.test` | Operasional toko, kasir, inventori, promo, laporan, dan refund                 |
| `cashier` | `cashier@wepos.test` | POS/Kasir, shift sendiri, order, pelanggan, serta absensi PIN                  |

Role tambahan yang tersedia pada sistem RBAC (`spatie/laravel-permission`): `inventory`, `finance`, dan `viewer`.

> [!WARNING]
> **Jangan pernah** menjalankan `php artisan db:seed` pada database produksi, dan pastikan `APP_DEMO=false`, `APP_ENV=production`, serta `APP_DEBUG=false` di lingkungan produksi.

---

## Verifikasi & Pengujian

```bash
# Backend & Web (jalankan dari backend/)
npm run typecheck
npm run lint
npm run build
php artisan test

# Flutter Mobile (jalankan dari wepos_mobile/)
flutter analyze
flutter test
```

> **Catatan CI Manual:** Workflow GitHub Actions di [`.github/workflows/laravel.yml`](.github/workflows/laravel.yml) dan [`.github/workflows/mobile.yml`](.github/workflows/mobile.yml) dijalankan secara **manual** melalui tab **Actions → Run workflow** (tidak otomatis berjalan saat *push* atau pembukaan PR).
>
> - Workflow Laravel mendukung opsi `build_package` untuk membangun arsip deploy backend.
> - Workflow Mobile mendukung opsi `verify_android` untuk membangun APK debug dan menjalankan smoke test pada emulator Android.
