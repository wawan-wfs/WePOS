# WePOS Mobile

Kasir Flutter untuk akun toko dengan izin POS. Login, cek shift, katalog, keranjang, pembayaran, antrean checkout offline, riwayat order, dan refund oleh owner/manager (dengan alasan wajib dan kunci idempoten) sudah aktif. Refund hanya muncul bila profil mengirim `can_refund: true` dan order berstatus `paid`/`completed`. Membuka/menutup shift, pelanggan, diskon, presensi, printer, dan laporan owner tetap di web.

## Alur kasir

1. Masuk dengan akun toko yang memiliki izin POS.
2. Aplikasi membaca `GET /shift/current`. Tanpa shift terbuka, pembayaran dinonaktifkan; buka shift di kasir web lalu tekan **Periksa lagi**.
3. Pilih produk (varian/tambahan bila ada), atur jumlah di keranjang, pilih tipe order, lalu bayar tunai atau non-tunai.
4. Total dan kembalian berasal dari server. Struk menampilkan `order_number` dan total server.

## Offline dan idempotensi

- Kunci idempotensi dibuat **sebelum** request pertama dan disimpan bersama payload di perangkat.
- Bila koneksi putus atau aplikasi mati, entry tetap `pending` dan dikirim ulang dengan kunci yang sama. Server mengembalikan order yang sama, bukan order kedua.
- Entry milik akun/toko lain ditandai **Perlu tindakan** dan tidak pernah dikirim memakai akun sekarang.
- Respons 200/201 tanpa `order_number` tidak pernah dianggap terkonfirmasi.
- Antrean bisa dilihat, dikirim ulang, atau dihapus manual lewat ikon kotak di AppBar.

## Jalankan

1. Jalankan dan migrasikan [Laravel](../README.md#jalankan-web-secara-lokal).
2. Gunakan Flutter stable (diuji dengan Flutter 3.50.1 / Dart 3.14.0). Jalankan `flutter pub get`, lalu `flutter run` dari folder ini.
3. Di layar login pilih **Atur alamat server**. Masukkan origin seperti `https://kasir.example.com`, tanpa path `/api`. Untuk emulator Android dengan Laravel lokal, build debug dapat memakai `http://10.0.2.2:8000`. Build profile/release hanya menerima HTTPS.
4. Token disimpan melalui penyimpanan aman platform dan terikat pada origin.

## Verifikasi

```bash
flutter analyze
flutter test
flutter test --dart-define=WEPOS_TEST_ORIGIN=http://127.0.0.1:8000 test/live_mobile_api_test.dart test/live_checkout_test.dart
```

Tes live membutuhkan server Laravel ter-seed dengan shift kasir terbuka. Build APK/AAB dan uji perangkat fisik belum dijalankan di lingkungan pengembangan ini; lihat [`docs/NEXT_PHASE5_PROMPT.md`](../docs/NEXT_PHASE5_PROMPT.md). [Kontrak API](../docs/MOBILE_API_V1.md)
