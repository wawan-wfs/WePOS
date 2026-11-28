# WePOS — Next Phase 5

Phase 4 selesai (2026-11-28): endpoint shift/riwayat, katalog varian & modifier, outbox offline, layar kasir, pembayaran, struk, dan antrean. Baca dulu `docs/MOBILE_API_V1.md`, `wepos_mobile/lib/services/checkout_outbox.dart`, `wepos_mobile/test/checkout_outbox_test.dart`, `backend/app/Http/Controllers/Mobile/OrderController.php`, dan `docs/NEXT_PHASE4_PROMPT.md`. Catat commit awal dan hasil tes.

Yang **belum** ada: build APK/AAB bertanda tangan dan uji perangkat fisik, sinkronisasi latar belakang, refund/void mobile, buka/tutup shift dari mobile, pelanggan/diskon di UI mobile, printer, presensi, laporan owner, dan pemantauan checkpoint macet di server.

## Progres

Ditandai 2026-11-28:

- [x] P1.1 Refund/void idempoten owner/manager: `POST /orders/{id}/refund` dengan tabel `refund_requests`, replay `meta.replayed`, `409` untuk kunci dipakai ulang atau refund lain berjalan, `403` tanpa `refund_orders`, `422` untuk alasan/order tidak valid. UI di riwayat order mobile (dialog alasan + kunci deterministik), tes `MobileRefundTest` dan `test/refund_ui_test.dart`.
- [x] P2.1 Pemantauan checkpoint macet: `php artisan wepos:monitor-checkpoints --minutes=5`, dijadwalkan tiap lima menit, membuat notifikasi `system` (tanpa menghapus data). Tes `MonitorCheckpointsCommandTest`.
- [ ] P0.1–P0.5 build bertanda tangan, uji perangkat, sinkronisasi latar, enkripsi lokal, bagikan struk — butuh Android SDK dan perangkat fisik.
- [ ] P1.2–P1.5 buka/tutup shift, pelanggan/diskon, printer, presensi.
- [ ] P2.2–P2.3 uji beban dan rekonsiliasi harian.

## P0 — Rilis dan ketahanan perangkat

1. Build `flutter build apk --release` dan `flutter build appbundle --release` dengan `applicationId` produksi, `minSdk` sesuai plugin, dan signing key dari Vault. Simpan artefak dan checksum.
2. Uji di perangkat fisik: mode pesawat tepat setelah tombol bayar, force-stop saat entry `sending`, logout saat antrean berisi entry milik akun lama, token kedaluwarsa setelah 12 jam, dan shift ditutup sebelum retry. Setiap kasus harus berakhir satu order atau nol, tidak pernah dua.
3. Tambahkan sinkronisasi latar belakang (`workmanager`/`BGTaskScheduler` + `connectivity_plus`) supaya antrean terkirim tanpa membuka app. Pertahankan aturan: origin akun harus cocok dan konfirmasi hanya dari 200/201 dengan `order_number`.
4. Amankan data lokal: enkripsi payload outbox, batasi retensi entry terkonfirmasi, dan tambahkan crash reporting (Sentry) tanpa PII berlebih.
5. Tambahkan aksi bagikan struk (PDF/share sheet) dari entry terkonfirmasi.

## P1 — Selesaikan fitur kasir yang masih di web

1. Refund/void idempoten khusus owner/manager, memakai pola checkpoint yang sama dengan checkout. UI wajib menampilkan alasan dan konfirmasi ganda.
2. Buka/tutup shift dari mobile bila produk memutuskan kasir boleh memulai hari dari HP; jika tidak, dokumentasikan keputusan dan pertahankan gating saat ini.
3. Pilih pelanggan dan diskon di keranjang dengan endpoint mobile baru; server tetap menghitung nominal.
4. Printer Bluetooth/USB untuk struk, dengan antrean cetak yang aman diulang.
5. Presensi dan ringkasan laporan owner bila masuk cakupan produk.

## P2 — Operasional server

1. Jadwalkan pemantauan `checkout_requests` berstatus `pending` lebih dari 5 menit dan `failed` berulang; kirim notifikasi, jangan hapus otomatis.
2. Uji beban checkout paralel dengan kunci sama dan kunci berbeda pada PostgreSQL/MySQL produksi, termasuk `FOR UPDATE` stok.
3. Tambahkan rekonsiliasi harian: order mobile vs `checkout_requests` vs pembayaran vs stok.

## Verifikasi wajib

- `cd backend && php artisan test` (SQLite) dan suite yang sama pada PostgreSQL.
- `cd wepos_mobile && flutter analyze && flutter test`, lalu tes live dengan `--dart-define=WEPOS_TEST_ORIGIN=<server ter-seed>`.
- Uji perangkat: APK release, mode pesawat, force-stop, logout, shift tutup, dan printer.
- Jangan force-push. Laporkan commit, artefak, hasil tes, dan keterbatasan yang tersisa.
