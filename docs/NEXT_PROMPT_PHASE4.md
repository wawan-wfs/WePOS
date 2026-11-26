# WePOS — Phase 4 / Large Development Batch

Lanjutkan dari branch dev/phase3-transaction-integrity pada repo wawan-wfs/WePOS. Baca PR kandidat, CHANGELOG.md dan docs/PHASE3_VERIFICATION.md. Jangan kehilangan perubahan Phase 3 atau menganggapnya sudah teruji.

## P0: Selesaikan acceptance sebelum rollout
- Jalankan manual Laravel CI/CD (build_package=true) dan WePOS Mobile CI (verify_android=true); pastikan SHA sesuai. Audit semua log, perbaiki kegagalan, jalankan ulang manual secara hemat. Verifikasi kedua race dan invariant ledger; uji DB produksi yang ditargetkan pada fixture terisolasi.
- Uji request benar-benar putus setelah commit, request paralel web vs mobile dan antar-toko, race nomor order, stok habis, update harga/stock, penutupan shift, perubahan role/token dan loyalty/kitchen. Pastikan backup/restore tidak menghasilkan duplikasi penjualan; desain server epoch/reconciliation dan aturan operasional restore.
- Uji outbox SQLite pada perangkat/emulator: crash sebelum dan sesudah request, resume, logout, ganti origin, ganti operator, pending yang ditolak, storage failure, double tap. Buat resolusi operator yang auditabel dan tidak memungkinkan penghapusan pending yang mungkin sudah dibayar.
- Jangan aktifkan write flag produksi sampai semua gate finansial lulus. Jangan force-push, jangan deploy otomatis.

## P1: Pengembangan besar
- Perluas POS mobile secara terukur: varian dan modifier, voucher, dine-in/takeaway, validasi meja/pelanggan, transaksi split payment setelah kontrak settlement aman, refund/void dan shift management dengan RBAC.
- Perkuat dashboard mobile/web (data nyata, KPI dan filter waktu per toko), desain UI/UX modern yang konsisten, pencarian katalog, aksesibilitas dan performance profiling; dokumentasikan screenshot dan hasil uji.
- Offline: pisahkan draft dari transaksi berkomitmen; antrean dengan identitas perangkat, retry backoff, status konflik, receipt recovery dan rekonsiliasi; jangan migrasikan event lama tanpa bukti tenant dan deduplikasi.
- Inventaris dan reports: transaction-level reconciliation, audit trail, indeks, pengujian stok paralel dengan purchase order/opname, uji volume dan database produksi.
- Presensi dan printer merupakan acceptance terpisah, jangan aktifkan API tanpa aturan privasi dan pengujian perangkat.
- Pertahankan fitur Phase 1/2, default read-only sampai gate write lulus. Audit source seluruh modul, perbaiki bug, jalankan pengujian regresi seluas mungkin. Buat APK dan paket backend hanya jika build berhasil.

## Handoff
Laporkan perubahan nyata, commit SHA, link PR dan run, jumlah tes yang sungguh dijalankan, failed/skipped, artefak, risiko dan progres berbasis gate. Buat CHANGELOG.md dan NEXT_PROMPT_PHASE5.md, berikan tombol lanjutkan pengembangan. GitHub Actions wajib manual trigger, tanpa deployment otomatis. Merge Phase 3 hanya setelah verifikasi dan sesuai izin pemilik.
