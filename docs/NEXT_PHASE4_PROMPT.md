# WePOS — Phase 4 (selesai)

**Status: selesai 2026-11-28.** Endpoint, outbox, dan layar kasir sudah terpasang dan teruji; pekerjaan lanjutan ada di [`NEXT_PHASE5_PROMPT.md`](NEXT_PHASE5_PROMPT.md). Dokumen di bawah adalah spesifikasi awal fase ini.

Mulai dari HEAD terbaru [wawan-wfs/WePOS](https://github.com/wawan-wfs/WePOS). Baca `docs/MOBILE_API_V1.md`, `backend/app/Http/Controllers/Mobile/OrderController.php`, `backend/tests/Feature/MobileCheckoutTest.php`, `docs/NEXT_PHASE3_PROMPT.md`, dan antrean SQLite di `wepos_mobile/lib/services/`. Catat commit dan bukti tes dari repo baru. Workflow GitHub tetap manual.

Status Phase 3: endpoint checkout backend sudah ada dan teruji di SQLite (harga server, satu order/pembayaran/stok/loyalty, idempotensi per toko+akun, replay setelah shift tutup, payload berbeda ditolak, kegagalan rollback dan bisa diulang). Yang **belum**: UI kasir mobile, outbox offline, uji database produksi, dan uji paralel dua proses nyata.

## P0 — Outbox offline dan UI kasir mobile

1. Bangun outbox lokal (SQLite) dengan kolom: id lokal, `idempotency_key` yang dibuat sebelum request pertama, hash payload, origin toko+akun, UUID, status `pending|sending|confirmed|needs_attention`, percobaan, dan waktu. Jangan pernah menandai `confirmed` tanpa respons 201/200 yang cocok dengan order id dan total.
2. Layar kasir: pilih produk/varian/modifier, keranjang, pelanggan, diskon, pembayaran tunai/non-tunai, dan struk dari respons server. Tampilkan `change_amount` dari server, bukan hitungan klien.
3. Alur putus koneksi: kirim → timeout → ulangi dengan kunci yang sama; bila `409 checkout_in_progress`, tunggu dan ulangi; bila `409 idempotency_key_reused`, blokir keranjang dan minta tindakan. Pulihkan struk lewat replay, bukan dengan kunci baru.
4. Ganti akun atau toko saat outbox berisi item `pending`: pertahankan item dengan origin aslinya, jangan kirim atas nama akun baru; tampilkan `needs_attention` bila origin tidak cocok. Uji process death, logout, token kedaluwarsa, dan shift ditutup di tengah antrean.
5. Shift: baca shift aktif dari akun. Bila shift tutup sebelum checkout terkirim, server menolak; jangan auto-buka shift dari perangkat.

## P1 — Endpoint pendukung

1. `GET /shift/current` (bearer + `access_pos`) untuk gating UI tanpa membuka shift.
2. `GET /orders?status=&date=&per_page=` dengan scope toko dan pagination, untuk riwayat dan rekonsiliasi outbox.
3. Refund/void idempoten untuk order mobile, memakai pola checkpoint yang sama.

## Verifikasi dan handoff

- Laravel: `php artisan test` harus hijau, termasuk `MobileCheckoutTest`.
- Jalankan suite yang sama pada database target produksi (mis. PostgreSQL/MySQL) dengan `DB_CONNECTION` di `.env.testing`; SQLite tidak membuktikan perilaku `FOR UPDATE` dan isolasi transaksi.
- Uji dua checkout paralel dengan kunci sama memakai dua proses (mis. `curl` paralel ke `php artisan serve`), lalu pastikan hanya satu order, satu pembayaran, dan satu pengurangan stok.
- Flutter: `flutter analyze`, `flutter test`, lalu APK di emulator dan perangkat fisik. Uji mode pesawat setelah tombol bayar.
- Jangan force-push atau deploy produksi. Laporkan commit, hasil tes, bukti artefak, dan keterbatasan. Buat `docs/NEXT_PHASE5_PROMPT.md` hanya bila masih ada pekerjaan tersisa.
