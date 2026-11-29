---
name: wepos-core
description: "Arsitektur dan aturan tidak-boleh-dilanggar WePOS (Laravel 12 + Inertia React + Flutter offline): baca peta repo, ikuti batas OrderService, store_id dan idempotency."
---
## Skill: Inti WePOS (wepos-core)
Expects Vault: nothing.
1. Baca `docs/REPO_MAP.md` dulu; itu peta struktur, alur uang dan alur offline. Kalau berubah, perbarui lewat skill `graphify`.
2. `app/Services/OrderService.php` adalah satu-satunya tempat harga, diskon, pajak, stok dan pembayaran dihitung. Controller web dan `Mobile/OrderController` memanggilnya; jangan menyalin logika uang ke controller, komponen React atau Flutter.
3. Setiap query data bisnis wajib menyaring `store_id`. Tidak ada global scope; kebocoran antar-toko adalah bug keamanan, bukan kosmetik. Untuk record milik toko lain, hasilkan 404, jangan 403.
4. Perubahan yang menyentuh uang, stok, atau checkout offline harus disertai test di `backend/tests/Feature` (sqlite `:memory:`) atau `wepos_mobile/test`, dan dijalankan sebelum melaporkan selesai.
5. Jangan mengubah bentuk idempotency mobile (`checkout_requests` + unique key, `checkout_outbox` Flutter) tanpa migrasi dan test pemutaran ulang.
6. Verifikasi minimum sebelum menjawab: `cd backend && php artisan test` dan `npm run build`; untuk Flutter `flutter analyze && flutter test`. Bila toolchain tidak ada (vendor/hosting), katakan itu, jangan mengklaim lulus.
7. Migrasi baru = file baru berstempel tanggal; jangan mengedit migrasi yang sudah dirilis. `reconcile_schema_drift` ada karena drift lama: periksa sebelum menambah kolom.
8. Jangan menghapus atau melemahkan test yang sudah ada untuk mendapatkan hasil hijau; laporkan kegagalan yang memang sudah ada sebelumnya.
