# WePOS — Next Phase 3

Mulai dari HEAD terbaru [wawan-wfs/WePOS](https://github.com/wawan-wfs/WePOS). Baca catatan pemulihan, kontrak API, `backend/app/Services/OrderService.php`, migrasi penjualan, suite POS, dan antrean SQLite mobile. Catat commit dan bukti tes dari repo baru. Workflow harus tetap manual.

## P0 — Checkout dan ledger

1. Buat endpoint checkout dengan bearer, izin POS, toko dari akun, dan shift aktif milik operator. Server menghitung harga, diskon, pajak, pembulatan, dan stok.
2. Simpan idempotency key sebelum request pertama. Rekam operasi pada scope toko/akun yang benar dengan hash payload. Pertahankan data lama secara non-destruktif. Replay dengan payload sama mengembalikan hasil yang konsisten, dan payload berbeda dengan key sama ditolak.
3. Pastikan satu checkout menghasilkan satu order dan pembayaran, satu pengurangan stok, serta satu kredit loyalty. Uji transaksi paralel, kegagalan di tengah operasi, putus koneksi setelah commit, retry setelah shift ditutup, dan key sama lintas toko/akun.
4. Uji SQLite dan database target produksi bila berbeda. Pertahankan perilaku kasir web. Jangan buka checkout mobile sebelum invariant ledger terbukti.

## P0 — Offline dan presensi

1. Rancang outbox yang menyimpan origin, tenant/akun, UUID dan status pending/terkirim/perlu intervensi. Jangan tandai terkirim tanpa konfirmasi API yang cocok.
2. Jangan replay data prototipe lama tanpa verifikasi identitas toko dan deduplikasi. Uji logout, perubahan server, process death, token habis, serta koneksi putus.
3. Pisahkan presensi, izin perangkat, kebijakan data biometrik, printer, dan kanal pembayaran dari rollout checkout.

## Verifikasi dan handoff

Jalankan Laravel dan Flutter secara manual. Uji APK di emulator terlebih dulu, kemudian perangkat fisik bila tersedia. Laporkan commit, tes/hasil ledger, bukti artefak, keterbatasan, dan buat `docs/NEXT_PHASE4_PROMPT.md`. Jangan force-push atau deploy produksi.
