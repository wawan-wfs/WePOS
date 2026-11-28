# WePOS

**Kasir web untuk restoran, kafe, dan retail.** Gunakan backend Laravel dan antarmuka React/Inertia untuk penjualan, shift, stok, dan laporan. WePOS Mobile Flutter menyediakan **kasir mobile**: login, cek shift, katalog varian/tambahan, checkout idempoten, antrean offline, dan riwayat order.

| Komponen | Lokasi |
| --- | --- |
| Web dan backend | [`backend/`](backend/) |
| Android dan iOS | [`wepos_mobile/`](wepos_mobile/) |
| Kontrak API | [`docs/MOBILE_API_V1.md`](docs/MOBILE_API_V1.md) |
| Catatan pemulihan | [`docs/RECOVERY_PHASE1_PHASE2.md`](docs/RECOVERY_PHASE1_PHASE2.md) |
| Pekerjaan berikutnya | [`docs/NEXT_PHASE5_PROMPT.md`](docs/NEXT_PHASE5_PROMPT.md) |

## Jalankan web secara lokal

Siapkan PHP 8.4 dengan `pdo_sqlite`, `mbstring`, `dom`, `fileinfo` dan `zip`, Composer 2, serta Node.js 20 sesuai konfigurasi proyek.

```bash
cd backend
composer install
npm ci --legacy-peer-deps
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed    # hanya untuk database demo baru
php artisan storage:link
npm run build
php artisan serve
```

Buka [localhost:8000](http://localhost:8000). Pada PowerShell, gunakan `Copy-Item .env.example .env` dan `New-Item -ItemType File database/database.sqlite` bila file belum ada. Jangan gunakan seed demo pada database produksi.

## CI manual

Workflow GitHub tidak berjalan saat push atau pembukaan PR. Di [Actions](https://github.com/wawan-wfs/WePOS/actions), pilih workflow, pilih branch yang akan diverifikasi, lalu **Run workflow**. Backend menjalankan build serta tes Laravel, sedangkan mobile memeriksa Flutter terhadap Laravel yang berjalan. Centang `build_package` untuk arsip backend atau `verify_android` untuk APK debug dan smoke test Android 35. Tidak ada deployment otomatis.

Untuk mobile, lihat [panduan Flutter](wepos_mobile/README.md). Kasir mobile mendukung transaksi dengan shift yang dibuka dari web. Membuka/menutup shift, refund, pelanggan, diskon, presensi, printer, dan laporan owner tetap di web.
