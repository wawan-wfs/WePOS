# Phase 3 — laporan verifikasi dan batas penerimaan

Tanggal: 24 November 2026. Baseline main: 168f56e195aa7791f9976abc7c19b0a743c4eeff; tree baseline identik dengan Phase 2 yang diuji. Source utama pilot: 2184299a0d3543e94e60084d536a9012868f8cde. Commit dokumentasi/CI berikutnya tidak mengubah enam blob PHP yang diuji.

## Bukti aktual
- Phase 2 Laravel run [44779559611](https://github.com/wawan-wfs/WePOS/actions/runs/44779559611) sukses; 116 tes, 945 assertions dan package. Phase 2 Flutter [44779794429](https://github.com/wawan-wfs/WePOS/actions/runs/44779794429) sukses; 7 tes, build Android dan emulator dilewati. Angka ini bukan hasil Phase 3.
- PHP CLI 8.4.24: keenam salinan source berikut memiliki hash Git yang sama dengan blob repo; semuanya lulus php -l.
  - CheckoutController.php: 4c698b8027eef4bc9782cee479229c7bfb050f7e
  - MobileCheckout.php: 3f48182e4cabdeef74262d4b798e828af5e7fcc1
  - migration mobile_checkout_receipts: 73dfd30859ea0a69b1c0985d815f9780cff5f894
  - config/mobile_checkout.php: 8ba2efe56aa6a668d62cd91415df6a751681cd07
  - routes/api.php: faf53d33538c8f2c0c62e5a6c5eaae5d146edbec
  - seed_mobile_checkout.php: 9d9fcc5c0be5578ef8768f39af093cd34da405be
- Delapan pemeriksaan pure atas metode normalize dan totals dari blob service di atas lulus (permutasi item dan tipe input, default, lima perubahan data yang mengubah hash, serta serialisasi total). Script reproduksi: backend/scripts/check-mobile-checkout-contract.php.
- Python race harness blob e1defd078a8bd8fec257c4748a56b4a53de67118 cocok SHA, lulus py_compile dan menolak origin non-lokal. Dua skenario balapan HTTP sebenarnya belum dijalankan.
- Belum tersedia checkout lengkap lokal dengan vendor, Composer dan Flutter; konektor tidak menyediakan workflow dispatch. Tidak ada hasil PHPUnit/Flutter baru, package Phase 3, APK, emulator, atau concurrency yang diklaim lulus.

## Gate verifikasi (4/10 = 40%; bukan feature parity atau kesiapan produksi)
1. PASS — baseline merge dan identitas tree terverifikasi.
2. PASS — lint enam blob PHP yang disebutkan di atas.
3. PASS — delapan pemeriksaan pure kontrak.
4. PASS — kompilasi Python dan guard origin.
5. PENDING — full PHPUnit dan regresi web.
6. PENDING — Flutter analyze dan tes termasuk HTTP nyata.
7. PENDING — dua race pada SQLite file multi-worker.
8. PENDING — package backend.
9. PENDING — build APK debug.
10. PENDING — Android emulator (smoke login, bukan acceptance UI checkout).

## Temuan dan batas scope
- Inventaris tree baseline 523 entri; review terfokus route API/web, OrderService, model transaksi dan stok, token/RBAC, shift, fixture, serta layanan mobile. Belum audit isi seluruh file atau screenshot UI.
- Cash only, IDR, takeaway, produk tanpa varian/modifier; manual discount membutuhkan izin. Tidak ada payment gateway atau settlement QRIS. Tidak ada jual offline final: outbox hanya menangani transaksi yang belum mendapat konfirmasi.
- Ledger menyimpan receipt historis minimal, bukan status refund terkini. Jangan menghapus ledger atau replay otomatis setelah restore snapshot lama. Restore/epoch recovery memerlukan desain tambahan.
- Pending tidak boleh dibuang saat 404, timeout, 409 atau 422; pilot fail closed. Workflow resolusi definitif oleh operator belum diimplementasikan. Outbox belum diuji process death, SQLite corruption atau device transfer. Tidak menyimpan token atau data pelanggan; DB lokal bukan enkripsi tambahan.
- MySQL/target produksi, konkurensi web versus mobile, inventory adjustment, nomor order global, perubahan role/token, penutupan shift paralel dan loyalty dengan kitchen belum terbukti. Semua harus diuji sebelum rollout.
- UI pilot belum diverifikasi visual; dashboard hanya ringkasan shift operator. UI web lama dipertahankan. Presensi/printer/refund mobile belum diaktifkan.

## Jalankan gate manual
Di GitHub Actions pilih branch dev/phase3-transaction-integrity, Laravel CI/CD dengan build_package=true dan WePOS Mobile CI dengan verify_android=true. Dua race berjalan pada workflow mobile tersebut. Default workflow tetap hanya workflow_dispatch; tidak ada deployment.
Dengan GitHub CLI yang sudah login:
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f verify_android=true

Jangan jalankan fixture pada database nyata atau mengaktifkan WEPOS_MOBILE_CHECKOUT_ENABLED pada server produksi. APK debug opsional dibangun dengan WEPOS_CHECKOUT_PILOT=true hanya untuk QA. Jangan merge kandidat sebelum gate lulus dan perubahan kritis ditinjau.
