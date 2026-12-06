# WePOS Mobile

Aplikasi kasir **Flutter (*offline-first*)** untuk operasional POS di perangkat Android dan iOS, terintegrasi langsung dengan **WePOS Laravel API v1 (`/api/v1`)**.

---

## Fitur Utama

- **Autentikasi aman terikat origin**: login menggunakan akun toko berizin `access_pos`, token disimpan lewat `flutter_secure_storage`, dan secara otomatis memvalidasi origin server (mode release/profile wajib **HTTPS**).
- **Manajemen Shift Kasir**: memeriksa shift aktif (`GET /shift/current`), membuka shift dengan kas awal, mencatat kas masuk/keluar, melihat ringkasan laci kas (mendukung mode *Blind Shift Close*), serta menutup shift.
- **Katalog & Cache Offline**: sinkronisasi produk, kategori, varian, modifier, dan barcode dari server dengan penyimpanan cache lokal (`OfflineCache`) sehingga kasir tetap responsif.
- **Keranjang & Checkout Idempoten**:
  - Pilihan tipe order (`dine_in`, `takeaway`, `delivery`), nomor meja, dan dukungan kalkulasi markup channel delivery (`GoFood`, `GrabFood`, `ShopeeFood`).
  - Dukungan pelanggan, perolehan & penukaran poin loyalitas, validasi voucher/promo, serta *split payment*.
  - Perhitungan total akhir dan kembalian disinkronkan dengan server.
- **Antrean Offline (Outbox)**: transaksi saat offline atau koneksi terputus tersimpan aman di perangkat dan dapat dikirim ulang tanpa risiko double-order berkat kunci idempotensi.
- **Cetak Struk Thermal Bluetooth**: dukungan cetak struk melalui koneksi **Bluetooth SPP (ESC/POS)** melalui `ThermalPrinterService`.
- **Riwayat Order & Refund**: melihat riwayat transaksi terbaru, cetak ulang struk, pembuatan & polling QRIS dinamis, serta refund terproteksi izin (`can_refund`) dengan alasan wajib dan kunci idempotensi.
- **Absensi PIN Staf**: dukungan panggilan API `POST /api/v1/attendance/pin` untuk absen masuk/keluar berbasis PIN 6 digit.

---

## Stack & Dependency (`pubspec.yaml`)

- **Dart SDK**: `^3.10.4`
- **State Management**: `provider`
- **Jaringan & Konektivitas**: `dio`, `connectivity_plus`
- **Penyimpanan Lokal & Keamanan**: `shared_preferences`, `flutter_secure_storage`
- **Format & UI**: `intl`, `cupertino_icons`
- **Tooling**: `flutter_lints`, `flutter_launcher_icons`, `flutter_test`

---

## Struktur Proyek (`lib/`)

```text
wepos_mobile/lib/
├── config/
│   ├── app_config.dart          # Konfigurasi origin API & timeout
│   └── theme.dart               # Tema warna, tipografi & mode gelap/terang
├── models/
│   ├── customer.dart            # Data pelanggan & poin loyalitas
│   ├── order.dart               # CartItem, SelectedModifier, model order
│   ├── product.dart             # Product, ProductVariant, Modifier, Category
│   ├── store_settings.dart      # Pengaturan pajak, QRIS, loyalitas, deliveryChannels, Discount
│   └── user.dart                # Profil operator & izin (canRefund, store)
├── providers/
│   ├── auth_provider.dart       # State sesi login, switch origin, logout
│   └── theme_provider.dart      # Preferensi tema aplikasi
├── screens/
│   ├── auth/login_screen.dart   # Login & pengaturan origin server
│   ├── cashier/
│   │   ├── cashier_screen.dart  # Layar kasir utama, shift & pembayaran
│   │   ├── cart_sheet.dart      # Sheet keranjang, pelanggan, promo & checkout
│   │   ├── orders_screen.dart   # Riwayat order, cetak ulang & refund
│   │   └── outbox_screen.dart   # Monitoring & kirim ulang antrean offline
│   └── catalog/catalog_screen.dart
├── services/
│   ├── api_service.dart         # Klien HTTP Dio ke /api/v1/* (termasuk pinCheckIn & QRIS)
│   ├── checkout_service.dart    # Builder payload checkout & orkestrasi outbox
│   ├── checkout_outbox.dart     # Mesin antrean checkout idempoten
│   ├── prefs_outbox_store.dart  # Persistensi outbox pada SharedPreferences
│   ├── offline_cache.dart       # Cache katalog & pengaturan toko offline
│   ├── mobile_session_store.dart# Penyimpanan aman token & metadata origin
│   └── thermal_printer_service.dart # Pencetak struk Bluetooth SPP ESC/POS
├── utils/money.dart             # Format mata uang Rupiah
└── main.dart                    # Entry point & provider setup
```

---

## Alur Kasir & Mekanisme Offline / Idempotensi

### Alur Operasional Kasir
1. Masuk menggunakan akun toko yang memiliki izin `access_pos`.
2. Aplikasi mengecek `GET /shift/current`. Bila belum ada shift aktif, buka shift langsung dari aplikasi (atau dari kasir web lalu tekan **Periksa lagi**).
3. Pilih produk (termasuk varian/modifier atau scan barcode), atur jumlah di keranjang, pilih tipe order/pelanggan/voucher bila perlu, lalu lakukan pembayaran tunai atau non-tunai (*split payment*).
4. Struk menampilkan `order_number`, total, dan kembalian resmi hasil perhitungan server, serta dapat dicetak ke printer thermal Bluetooth.

### Jaminan Offline & Idempotensi
- Kunci idempotensi (UUID) dibuat **sebelum** request checkout pertama dikirim dan disimpan bersama payload di perangkat.
- Jika jaringan terputus atau aplikasi tertutup sebelum menerima respons, item tetap berstatus `pending` di Outbox dan dikirim ulang memakai kunci yang sama — server mengembalikan order yang sama (`200`), bukan membuat transaksi ganda.
- Entry Outbox milik akun atau toko berbeda ditandai **Perlu tindakan** dan tidak pernah dikirim menggunakan sesi aktif sekarang.
- Respons `200`/`201` tanpa `order_number` tidak pernah dianggap terkonfirmasi. Kasir dapat meninjau, mengirim ulang, atau menghapus antrean secara manual lewat ikon Outbox pada AppBar.

---

## Menjalankan Secara Lokal

1. Pastikan server Laravel sudah berjalan dan termigrasi (lihat [`README.md` utama](../README.md#quick-start-lokal)).
2. Siapkan Flutter SDK (mendukung Dart `^3.10.4`), lalu jalankan dari direktori `wepos_mobile/`:

```bash
flutter pub get
flutter run
```

3. Pada layar login, ketuk **Atur alamat server**:
   - Masukkan origin tanpa akhiran `/api`, misalnya `https://kasir.example.com`.
   - Untuk **emulator Android** di mode debug terhadap Laravel lokal (`php artisan serve`), gunakan `http://10.0.2.2:8000`.
   - Build **profile/release** menolak URL non-HTTPS demi keamanan token.

---

## Build Rilis & Ikon Aplikasi

```bash
# Build APK Android release
flutter build apk --release

# Build Android App Bundle (Play Store)
flutter build appbundle --release

# Regenerasi ikon launcher Android (konfigurasi di pubspec.yaml)
dart run flutter_launcher_icons
```

---

## Verifikasi & Pengujian

```bash
# Analisis statis Dart/Flutter
flutter analyze

# Seluruh unit & widget test offline (38+ skenario)
flutter test

# Tes integrasi live terhadap server Laravel lokal yang sudah ter-seed dan membuka shift
flutter test --dart-define=WEPOS_TEST_ORIGIN=http://127.0.0.1:8000 test/live_mobile_api_test.dart test/live_checkout_test.dart
```

Referensi terkait:
- [`README.md` Utama](../README.md)
- [`docs/MOBILE_API_V1.md`](../docs/MOBILE_API_V1.md)
- [`docs/openapi.json`](../docs/openapi.json)
