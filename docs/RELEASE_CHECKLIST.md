# WePOS Release & Deployment Checklist

Dokumen ini merangkum langkah verifikasi sebelum merilis WePOS (Backend Laravel, Web Inertia/React, dan Aplikasi Kasir Mobile Flutter) ke produksi.

---

## 1. Backend Laravel (`backend/`)

1. **Konfigurasi Environment**
   - `APP_ENV=production` dan `APP_DEBUG=false`
   - `APP_URL=https://domain-anda` serta `SESSION_SECURE_COOKIE=true`
   - Pastikan driver database (`mysql`, `pgsql`, atau `sqlite`) dan `APP_KEY` terisi valid.
2. **Migrasi & Optimasi**
   - Jalankan `php artisan migrate --force`
   - Jalankan `php artisan config:cache && php artisan route:cache && php artisan view:cache`
   - Pastikan symlink penyimpanan publik aktif: `php artisan storage:link`
3. **Scheduler & Keamanan**
   - Pastikan cron server menjalankan `php artisan schedule:run` setiap menit agar perintah `wepos:monitor-checkpoints` dan backup/prune otomatis berjalan.
   - Pastikan HTTPS diaktifkan di reverse proxy; header pertahanan (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`) otomatis disisipkan oleh `SecurityHeaders`.
   - Health check endpoint: `GET /up` (harus mengembalikan HTTP 200).
   - Fitur `/backup*` dibatasi khusus peran `owner`.

---

## 2. Web Frontend (`backend/resources/js/`)

1. **Build Produksi**
   - Jalankan `npm ci`
   - Jalankan `npm run typecheck && npm run lint && npm run build`
   - Pastikan folder `backend/public/build` terkompilasi tanpa error maupun warning.
2. **Smoke Check Browser**
   - Login Owner → uji `/pos` (desktop `>= 900px` split-screen, varian, modifier, PB1/pembulatan, order Rp 0, bayar & struk).
   - Uji `/ingredients` (tambah bahan & catat waste), `/products/{id}/edit` (simpan resep BOM), `/purchase-orders` (terima sebagian → penuh), dan `/reports` (verifikasi P&L & ekspor CSV).

---

## 3. Aplikasi Kasir Mobile Flutter (`wepos_mobile/`)

> Jalankan di mesin/CI yang memiliki Flutter SDK & Android SDK:

1. **Static Analysis & Unit/Widget Tests**
   - `cd wepos_mobile`
   - `flutter pub get`
   - `flutter analyze`
   - `flutter test`
2. **Release APK / AAB Build**
   - `flutter build apk --release` (atau `flutter build appbundle --release`)
3. **Uji Perangkat Fisik Android**
   - Pairing printer thermal Bluetooth 58mm di pengaturan Android → buka menu **Printer struk** → scan, hubungkan, dan tes cetak.
   - Uji **buka shift** & **tutup shift** langsung dari layar kasir.
   - Uji scan **barcode/SKU** pada pencarian produk.
   - Uji **mode offline**: matikan jaringan, lakukan 2+ checkout, tutup lalu buka ulang aplikasi (*cold start*), nyalakan jaringan, dan pastikan antrean outbox tersinkronisasi otomatis tanpa transaksi ganda.
