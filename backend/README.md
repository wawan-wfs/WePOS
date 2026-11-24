# WePOS Backend

Laravel 12 melayani web React/Inertia dan API mobile baca-saja. Lihat [README utama](../README.md) untuk setup lokal dan [kontrak API](../docs/MOBILE_API_V1.md) untuk integrasi.

- Jalankan `npm run build` sebelum `php artisan test` agar tes Inertia mendapat manifest Vite.
- PHPUnit memakai SQLite in-memory. Smoke test migrasi dan seed di workflow memakai file SQLite terpisah. Tes khusus restore membuat file SQLite sendiri.
- Backup aplikasi mendukung SQLite. Pakai alat mesin database untuk MySQL/PostgreSQL. Uji pemulihan di salinan data dan jadwalkan jendela perawatan sebelum mengembalikan database aktif.

## Paket backend

Untuk membuat paket melalui GitHub Actions, jalankan workflow Laravel secara manual dengan `build_package`. Paket memuat kode, aset Vite, dependency Composer runtime, dan `.env.example`. Paket tidak membawa `.env`, database, storage atau cache konfigurasi runner.

1. Siapkan konfigurasi target secara terpisah, dengan HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, `APP_DEMO=false`, database target dan `APP_KEY` persisten. Buat kunci hanya untuk instalasi baru.
2. Sambungkan storage persisten. Siapkan `storage/app/public`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/framework/views`, `storage/logs`, dan `bootstrap/cache` dengan akses tulis untuk proses aplikasi.
3. Jadikan `public/` sebagai document root dan jalankan `php artisan storage:link`. Setelah backup dan konfigurasi siap, lakukan migrasi di server target. Jangan jalankan seeder demo di produksi.
4. Periksa `/up`, login, izin kasir, alur transaksi, dan jadwal backup.
