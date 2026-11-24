# WePOS Mobile

Mode Phase 2 mendukung login, profil, produk, kategori, informasi toko, dan logout. Aplikasi ini baca-saja. Gunakan web untuk checkout, shift, presensi, dan printer.

## Jalankan

1. Jalankan dan migrasikan [Laravel](../README.md#jalankan-web-secara-lokal).
2. Gunakan Flutter 3.38.5 dengan Dart 3.10.4. Jalankan `flutter pub get --enforce-lockfile`, lalu `flutter run` dari folder ini.
3. Di layar login pilih **Atur alamat server**. Masukkan origin seperti `https://kasir.example.com`, tanpa path `/api`. Untuk emulator Android dengan Laravel lokal, build debug dapat memakai `http://10.0.2.2:8000`. Build profile/release hanya menerima HTTPS.
4. Masuk dengan akun toko yang memiliki izin POS. Token disimpan melalui penyimpanan aman platform dan terikat pada origin. Perpindahan server menghapus token sebelumnya.

Jalankan `flutter analyze --no-fatal-infos --no-fatal-warnings` dan `flutter test` secara lokal. Tes live di workflow manual berkomunikasi dengan Laravel dan SQLite demo yang terisolasi. Untuk APK debug dan smoke test emulator, gunakan input `verify_android` di GitHub Actions.

Kode prototipe checkout/presensi tidak dipasang pada navigasi aktif. Tidak ada replay transaksi offline atau penandaan presensi sebagai terkirim tanpa konfirmasi API. [Kontrak API](../docs/MOBILE_API_V1.md)
