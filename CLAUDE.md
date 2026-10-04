# CLAUDE.md — Memory proyek WePOS

> File ini adalah "memory" proyek untuk sesi Claude Code berikutnya. Baca ini dulu sebelum menyentuh kode.
> Detail lanjutan ada di `docs/` (ARCHITECTURE, BUSINESS_LOGIC, DESIGN_SYSTEM, KNOWN_ISSUES, CHANGELOG).
> Bahasa UI & pesan error: **Bahasa Indonesia**. Komentar kode & dokumentasi teknis: campuran ID/EN.

## 1. Apa ini

**WePOS (WePOS Solo)** — aplikasi Point of Sale (kasir) untuk F&B / retail kecil di Indonesia.
Satu toko (`Store`) → banyak user dengan role/permission. Fitur utama: POS/kasir, order, meja & reservasi,
kitchen display, produk/kategori/modifier/diskon, stok (inventory, opname, supplier, purchase order),
pelanggan + loyalti, shift kasir + kas masuk/keluar, pengeluaran, laporan & analitik, karyawan & role,
pengaturan toko/struk/pajak, notifikasi, activity log, backup.

Repo: monorepo kecil. **Semua kode aplikasi ada di `backend/`** (Laravel + Inertia React). Root hanya berisi
`.github/workflows/laravel.yml`, `CLAUDE.md`, `docs/`.

## 2. Stack

| Layer | Teknologi |
|---|---|
| Backend | PHP ^8.2 (CI pakai 8.4), Laravel 12, Inertia-laravel 2, spatie/laravel-permission 6, tightenco/ziggy |
| Frontend | React 19 + TypeScript 5.9, Inertia React 2, Vite 5.4, Tailwind v4 (`@tailwindcss/vite`), lucide-react, zustand/zod/react-hook-form (terpasang, jarang dipakai) |
| DB | SQLite default (`DB_CONNECTION=sqlite`); session/cache/queue = database |
| Test | PHPUnit 11 (`php artisan test`), `phpunit.xml` pakai SQLite in-memory |
| CI | GitHub Actions `laravel.yml`: composer install → `npm ci --legacy-peer-deps` → `npm run build` → migrate → seed → test |

## 3. Perintah penting (jalankan dari `backend/`)

```bash
composer install            # di sandbox: tambahkan --ignore-platform-reqs bila PHP < 8.4
npm ci --legacy-peer-deps   # --legacy-peer-deps WAJIB (konflik peer dep)
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
npm run dev                 # vite dev server  | npm run build → public/build (di-gitignore)
php artisan serve
php artisan test            # PHPUnit
npx tsc --noEmit            # typecheck (harus bersih)
```

Akun demo (DatabaseSeeder + DemoDataSeeder): `owner@wepos.test`, `manager@wepos.test`, `cashier@wepos.test`, password `password`.

## 4. Peta kode (`backend/`)

- `routes/web.php` — SEMUA route (tidak ada api.php). Dikelompokkan per permission middleware (`permission:xxx`).
- `app/Http/Controllers/*` — 1 controller per fitur; mayoritas `Inertia::render('Folder/Index', props)`. Endpoint JSON dipakai POS (`/pos/*`, `/shifts/*`).
- `app/Http/Middleware/HandleInertiaRequests.php` — shared props: `auth.user` (roles + permissions), `store`, `notifications.unreadCount`, `flash`, `ziggy`.
- `app/Models/*` — Eloquent. Tabel `restaurant_tables` ↔ model `Table`. Semua data di-scope `store_id`.
- `database/migrations`, `database/seeders` (Database, DemoData, NewFeatures).
- `resources/js/app.tsx` — bootstrap Inertia, `ToastProvider`, resolve `./Pages/**/*.tsx`. Alias `@` → `resources/js`.
- `resources/js/Layouts/AuthenticatedLayout.tsx` (sidebar + header), `GuestLayout.tsx` (login).
- `resources/js/Components/ui/index.tsx` — design-system komponen (Button, Input, Select, Card, Badge, Modal, Dropdown, Table, Tabs, Toast, StatCard, …).
- `resources/js/Pages/<Fitur>/*.tsx` — 1 folder per fitur (lihat daftar di §7).
- `resources/css/app.css` — design tokens + utility CSS buatan sendiri (lihat §6 gotcha!).
- `resources/js/hooks/useTheme.ts` — dark/light (`data-theme` di `<html>`, key localStorage `wepos-theme`).
- `resources/js/types/index.ts` — tipe domain bersama.

## 5. Model domain (ringkas)

`Store` 1—N `User`, `Category`, `Product`, `Order`, `Shift`, `Customer`, `Discount`, `Supplier`, `PurchaseOrder`, `Table`, `Reservation`, `Expense`, `Notification`, `Tax`.
`Product` N—N `Modifier` (pivot `product_modifier`) 1—N `ModifierOption`; `Product` 1—N `ProductVariant`, `StockLedger`.
`Order` 1—N `OrderItem` (1—N `OrderItemModifier`), 1—N `Payment`, 1—N `Refund`; belongs to `Shift`, `User` (kasir), `Customer`, `Discount`.
`Shift` 1—N `CashDrawerLog` (cash_in/cash_out). Stok = `products.stock_quantity` + ledger append-only `stock_ledgers`.

Permission (Spatie, guard `web`) & role seed: lihat `DatabaseSeeder` — role `owner` (semua), `manager`, `cashier`, `inventory`, `finance`, `viewer`.
Sidebar menyaring menu dari `auth.user.permissions`.

## 6. GOTCHA yang sering menggigit

1. **CSS ganda**: `app.css` meng-import Tailwind v4 *dan* mendefinisikan reset `* { margin:0; padding:0 }` + ratusan utility handmade
   (`.p-4`, `.gap-3`, `.flex`, `.grid-cols-3`, …) **tanpa @layer**. CSS tanpa layer menang atas utility Tailwind (yang berada di `@layer utilities`),
   sehingga utility Tailwind yang mengatur margin/padding **tidak bekerja** kecuali ada versi handmade-nya di `app.css`.
   → Kalau class tidak berefek, cek/tambah di `app.css` (atau pakai `style={{}}`/class komponen seperti `.card`, `.btn`).
2. Theme: default dark; `[data-theme="light"]` override variabel & beberapa komponen. Gunakan `var(--bg-*)`, `var(--text-*)`, `var(--border-*)`, jangan hardcode warna.
3. `npm ci` butuh `--legacy-peer-deps`. `public/build` tidak di-commit.
4. POS (`Pages/POS/Index.tsx`) **tidak** memakai `AuthenticatedLayout` (fullscreen) dan memanggil endpoint JSON via `fetch` + CSRF meta.
5. Migrasi punya *schema drift* historis (tabel suppliers/purchase_orders/… dibuat di migrasi 2024 lalu dilewati migrasi 2025 via `hasTable`).
   Perbaikan drift ada di migrasi `*_reconcile_schema_drift.php` — selalu cek kolom nyata sebelum menambah field.
6. Bahasa: pesan validasi/flash berbahasa Indonesia; label status order via accessor `status_label`.
7. Jangan commit `database/database.sqlite`, `.env`, `node_modules`, `vendor`, `public/build`.

## 7. Halaman (Inertia pages) → controller → permission

| Halaman | Route | Permission |
|---|---|---|
| Dashboard | `/dashboard` | (login) |
| POS | `/pos` | `access_pos` |
| Orders (+Show) | `/orders` | `view_orders` |
| Tables / Reservations / Kitchen | `/tables` `/reservations` `/kitchen` | `access_pos` |
| Products (+Create/Edit/Show), Categories, Modifiers | `/products` `/categories` `/modifiers` | `view/create/edit/delete_products`, `manage_categories`, `edit_products` |
| Discounts | `/discounts` | `apply_discount` |
| Inventory, Stock Opname, Suppliers, Purchase Orders | `/inventory` `/stock-opname` `/suppliers` `/purchase-orders` | `view_inventory`, `stock_opname`, `manage_inventory` |
| Customers (+Show) | `/customers` | `view_customers` / `manage_customers` |
| Shifts (+Show) | `/shifts` | `access_pos` |
| Expenses | `/expenses` | `manage_expenses` |
| Reports, Analytics, Export CSV | `/reports` `/analytics` `/export/*` | `view_reports`, `export_reports` |
| Employees, Roles | `/employees` `/roles` | `manage_users`, `manage_roles` |
| Settings (Store/Receipt/Tax/Notifications/Appearance), Activity Log, Backup | `/settings*` `/storesetting` `/activity-log` `/backup` | `manage_settings` |
| Notifications | `/notifications` | (login) |

## 8. Alur bisnis inti (versi singkat — lengkap di `docs/BUSINESS_LOGIC.md`)

1. Kasir **wajib buka shift** (`/shifts/open`, kas awal) sebelum membuat order.
2. `POST /pos/orders` → validasi stok → hitung subtotal (+modifier) → diskon/voucher → pajak → service charge → simpan order `pending/unpaid`.
3. `POST /pos/orders/{id}/pay` → simpan `Payment`, `markAsPaid`; jika `kitchen_display_enabled` & tipe dine_in/takeaway → status `processing` (muncul di Kitchen), selain itu `complete()` langsung.
4. `complete()` memotong stok (hanya produk `track_stock`) via `Product::adjustStock` → `StockLedger`, menaikkan statistik pelanggan.
5. Kitchen: `pending/processing → ready → completed`. Shift ditutup → hitung `expected_cash`, `cash_difference`.

## 9. Konvensi kerja

- Jangan buat PR kecuali diminta; user pemilik repo ini meminta **push langsung ke `main`** pada sesi pengembangan awal.
- Setiap perubahan: `npx tsc --noEmit` + `npm run build` + `php artisan test` harus hijau sebelum push.
- Tambah test Feature untuk setiap bug backend yang diperbaiki (`tests/Feature`).
- UI baru: pakai komponen `@/Components/ui`, token CSS, dan helper animasi (lihat `docs/DESIGN_SYSTEM.md`); hormati `prefers-reduced-motion`.
