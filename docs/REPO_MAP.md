# WePOS — Repo Map

Peta teknis repo ini. Perbarui saat struktur berubah (lihat skill `graphify`).

## 1. Produk

WePOS adalah POS (point of sale) untuk satu toko, dipakai dua klien:

- **Web** (`backend/resources/js`) — layar kasir, manajemen katalog/stok, laporan, pengaturan, backup.
- **Mobile Flutter** (`wepos_mobile`) — kasir offline-first untuk Android/iOS lewat REST API `/api/v1`.

Satu instalasi = satu `stores` row. `store_id` selalu dikirim eksplisit di query; tidak ada global scope tenant.

## 2. Stack

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 12, PHP ^8.2 (CI: 8.4), SQLite default (`.env.example`), MySQL didukung |
| Web UI | Inertia 2 + React 19 + TypeScript 5.9, Vite 5.4, Tailwind CSS v4 (`@import "tailwindcss"`) |
| Web state | Zustand/hooks lokal (`hooks/usePosCart`, `useTheme`, `useMotion`) |
| Otorisasi | spatie/laravel-permission (roles & permissions) + middleware `role:` |
| Auth mobile | Guard kustom `mobile-bearer` (`config/auth.php`), token di tabel `mobile_tokens`, rate limit `mobile-login` |
| Mobile | Flutter + Provider + `shared_preferences` + SQLite lokal, outbox offline |
| CI | `.github/workflows/laravel.yml` (PHPUnit), `mobile.yml` (Flutter analyze/test) |

## 3. Struktur backend

```
backend/
  app/Http/Controllers/       web (Inertia) — POS, Orders, Products, Inventory, Reports, Settings, ...
  app/Http/Controllers/Mobile/ Catalog, Session, Shift, Order  (REST /api/v1)
  app/Http/Middleware/        EnsureMobileCatalogAccess, HandleInertiaRequests
                              (alias role/permission dari spatie didaftarkan di bootstrap/app.php)
  app/Models/                 28 model (lihat §5)
  app/Observers/              audit/hook model
  app/Services/OrderService.php  SATU-SATUNYA tempat aturan uang & stok
  app/Support/                helper
  app/Console/Commands/       perintah artisan (monitor checkpoint, backup, prune)
  routes/web.php (279 ln)     136 deklarasi Route:: (termasuk grup & resource)
  routes/api.php (32 ln)      14 deklarasi Route:: mobile v1 — kontraknya di docs/openapi.json
  resources/js/Pages/         40 halaman Inertia
  resources/js/Components/    ui/* (core, data, feedback, overlay, motion, charts), pos/*
  resources/css/app.css       2.996 ln — design token + komponen glassmorphism, dark-first
  tests/Feature/              16 test PHPUnit, sqlite :memory:
```

## 4. Struktur mobile

```
wepos_mobile/lib/
  config/     app_config (validasi origin HTTPS, sync 30s, max 100 order offline), theme
  models/     customer, employee, order, product, shift, user, ...
  providers/  auth, pos, shift, theme
  screens/    auth, cashier (cart_sheet, orders, outbox), pos (pos_screen 3.391 ln),
              catalog, attendance, dashboard, owner (laporan, karyawan, expense, shift)
  services/   api_service, checkout_service, checkout_outbox, database_service,
              sync_service, print_service, notification_service, prefs_outbox_store
  test/       8 test (widget, outbox, session, refund, live API/checkout)
```

## 5. Model data (inti)

- **Katalog**: `categories`, `products`, `product_variants`, `modifiers`, `modifier_options`, `discounts`, `taxes`
- **Penjualan**: `orders`, `order_items`, `order_item_modifiers`, `payments`, `refunds`, `refund_requests`
- **Kas & shift**: `shifts`, `cash_drawer_logs`, `expenses`
- **Stok**: `stock_ledgers`, `purchase_orders`(+items), `suppliers`, `stock_opname` (via InventoryController)
- **Pelanggan/meja**: `customers`, `tables`, `reservations`
- **Platform**: `stores`, `users` (roles/permissions), `activity_logs`, `notifications`, `mobile_tokens`, `checkout_requests`

## 6. Alur uang (satu sumber kebenaran: `OrderService`)

1. `price()` — harga selalu dari DB; diskon → tukar poin → service charge → pajak (dukung tax-inclusive), dibulatkan ke rupiah utuh.
2. `assertStock()` — cek stok saat order dibuat, `lockForUpdate()` opsional.
3. `create()` — insert order + item dalam `DB::transaction`; poin loyalitas dipotong di sini (`lockForUpdate`) agar tidak bisa dipakai dua kali.
4. `pay()` — `Order::lockForUpdate()`, potong stok **saat lunas**, catat `Payment`, `StockLedger`, `ActivityLog`, notifikasi.
5. `cancel()` / `refund()` — stok dikembalikan, jurnal stok tercatat, poin yang terpakai dikembalikan (`loyalty_points_used`).

Aturan ini dipakai web POS dan API mobile. Jangan menduplikasi logika harga di tempat lain.
Loyalitas: 1 poin = `settings.loyalty_point_value` rupiah saat ditukar (0 = nonaktif), perolehan Rp `loyalty_idr_per_point` per poin.

## 7. Alur mobile offline

`pos_screen` → `checkout_service` → `checkout_outbox` (antrean lokal ber-idempoten) → `POST /api/v1/orders` dengan idempotency key → `checkout_requests` di server menyimpan status (pending/succeeded/failed) → `sync_service` memutar ulang tiap 30 detik, `outbox` dipangkas setelah konfirmasi.

Endpoint: `POST /api/v1/auth/*`, `GET /api/v1/catalog`, `GET/POST /api/v1/shifts`, `GET/POST /api/v1/orders`, `POST /api/v1/orders/{id}/refund`.

## 7b. Self-order QR per meja

Tamu memindai QR meja → `GET /self-order/{token}` (publik, tanpa auth) → pesan → order `pending`/`unpaid` milik shift kasir yang terbuka, dibayar di kasir.
- Token: `restaurant_tables.order_token` (40 karakter, unique, dibuat otomatis di migration + `creating` event).
- Keamanan: tanpa user login, jadi scope `BelongsToStore` tidak aktif — setiap query di `SelfOrderController` memfilter `store_id` dari meja secara eksplisit; produk luar toko ditolak (422); token salah/meja nonaktif = 404; `throttle:self-order` 10/menit/IP.
- Kasir: halaman Meja punya menu "QR self-order" per meja (tampilkan + cetak, error correction tinggi).
- Lihat `tests/Feature/SelfOrderTest.php` untuk perilaku yang dijanjikan.

## 8. Test & verifikasi

```bash
# backend (butuh composer install)
cd backend && php artisan test          # 16 feature test, sqlite :memory:
# web build / type check / lint
cd backend && npm run build && npm run typecheck && npm run lint
# mobile
cd wepos_mobile && flutter analyze && flutter test
```

Test memakai `withoutVite()` (lihat `tests/TestCase.php`), jadi tidak butuh `public/build/manifest.json`.
PWA: `public/manifest.webmanifest`, `public/sw.js` (hanya cache aset build + `offline.html`; HTML ber-autentikasi tidak pernah di-cache), didaftarkan di `resources/js/bootstrap.js` hanya saat build produksi.

## 9. Hal yang perlu diketahui sebelum mengubah

- Semua model ber-`store_id` memakai trait `App\Models\Concerns\BelongsToStore`: scope global memfilter `store_id` dari user yang sedang login. Query di console/queue/seeder sengaja tidak terfilter (tanpa user). Tetap tulis filter eksplisit untuk query lintas-toko yang disengaja (`withoutGlobalScope('store')`).
- `OrderService` adalah batas transaksi; jangan menulis order dari controller.
- Idempotency mobile bergantung pada `checkout_requests` + unique key; jangan ubah payload key tanpa migrasi.
- Kontrak REST mobile ada di `docs/openapi.json`; `backend/tests/Feature/OpenApiContractTest.php` gagal kalau route `api/v1` dan spec tidak lagi sama, jadi ubah keduanya bersamaan.
- UI memakai token di `app.css`; jangan menambah hex/ukuran font lepas.
- Ada file debug di root backend (`check_cashier_menu.php`, `check_roles.php`) dan log nyasar di `wepos_mobile/` (`anly.txt`, `analyze_output.txt`, `build_log.txt`, `verbose_log.txt`).
