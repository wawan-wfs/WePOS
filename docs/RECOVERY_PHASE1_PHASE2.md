# Pemulihan WePOS Phase 1 dan Phase 2

Source dasar di repo baru berasal dari `d208241`, versi `Full Code and Mobile` yang dipush dari PC. Snapshot asli Phase 2 `ce17e48` tidak dapat dibaca dari repo lama. Pemulihan ini menerapkan kembali perubahan dari file validasi yang tersisa dan catatan implementasi. Commit hasil pemulihan bukan salinan Git bit-identik dari `ce17e48`.

| Area | Dipulihkan |
| --- | --- |
| Phase 1 | Isolasi SQLite in-memory untuk PHPUnit, smoke migrasi dan seed, tes restore database dan foto, paket backend tanpa konfigurasi/runtime data |
| Phase 2 Laravel | API bearer dengan batas waktu, rate limiting saat login, logout/cabut token, profil dan katalog dengan pemisahan toko |
| Phase 2 Flutter | Pengaturan origin, penyimpanan token melalui platform, katalog baca-saja, widget/unit tests dan tes Flutter ke Laravel |
| Android | Cabang debug mengizinkan HTTP pengembangan, workflow membuat APK debug dan menguji APK yang sama pada emulator jika opsi dipilih |
| Otomasi | Workflow hanya `workflow_dispatch`. Tidak ada run otomatis saat push/PR dan tidak ada deployment otomatis |

Riwayat di repo lama mencatat 116 tes Laravel, 7 tes Flutter dan smoke Android lulus pada Phase 2 yang asli. Hasil itu bukan bukti bahwa commit pemulihan telah diuji. Lihat run manual pada repo baru untuk hasil yang berlaku.

Checkout, perubahan stok, pembayaran, presensi, printer, iOS pada perangkat, dan sinkronisasi offline tidak termasuk dalam acceptance pemulihan ini.
