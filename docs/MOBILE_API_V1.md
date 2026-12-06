# WePOS Mobile API v1

Gunakan prefix `/api/v1`, HTTPS di luar pengembangan debug, dan `Accept: application/json`. API tidak memakai cookie sesi web sebagai pengganti bearer.

| Metode dan path | Syarat | Respons |
| --- | --- | --- |
| `POST /auth/login` | JSON `email` dan `password` | 200, `token`, `token_type`, `expires_in` dan `user` |
| `GET /auth/user` | Bearer | 200, profil akun dan toko |
| `POST /auth/logout` | Bearer | 204, token ini dicabut |
| `GET /products` | Bearer + `access_pos` | 200, `data` dan `meta`, hingga 100 produk aktif per halaman, parameter `page` serta `category_id` opsional |
| `GET /categories` | Bearer + `access_pos` | 200, kategori aktif dan hitungan produk aktif di toko |
| `GET /store/settings` | Bearer + `access_pos` | 200, profil dan pengaturan toko yang diizinkan |
| `POST /orders/checkout` | Bearer + `access_pos`, kunci idempotensi | 201 order baru; 200 replay; lihat bagian checkout |
| `GET /orders` | Bearer + `access_pos`, `status`, `per_page`, `page` | 200, riwayat order toko, terbaru dulu, maksimal 50 per halaman |
| `GET /orders/{id}` | Bearer + `access_pos` | 200, struk order milik toko token; 404 untuk order toko lain |
| `POST /orders/{id}/qris` | Bearer + `access_pos` | 200, buat transaksi & payload `qr_string` QRIS dinamis |
| `GET /orders/{id}/qris/status` | Bearer + `access_pos` | 200, status transaksi QRIS dinamis & `payment_status` order |
| `POST /orders/{id}/refund` | Bearer + izin `refund_orders`, kunci idempotensi | 200 order refund + order asal; 409/422 sesuai aturan; lihat bagian refund |
| `GET /shift/current` | Bearer + `access_pos` | 200, `data.shift` shift milik akun atau `null` |
| `POST /shift/open` | Bearer + `access_pos`, `opening_cash` | 201, membuka shift baru untuk akun token; 422 bila sudah ada shift aktif |
| `POST /shift/close` | Bearer + `access_pos`, `closing_cash` | 200, menutup shift aktif beserta `expected_cash` dan `cash_difference` |
| `POST /shift/cash-log` | Bearer + `access_pos`, `type`, `amount`, `reason` | 201, mencatat kas masuk (`cash_in`) atau kas keluar (`cash_out`) pada shift aktif |
| `GET /shift/summary` | Bearer + `access_pos` | 200, ringkasan kas (`expected_cash`/`cash_sales` bernilai `null` saat `blind_close: true`) & breakdown metode bayar shift aktif |
| `GET /discounts` | Bearer + `access_pos` | 200, daftar diskon/voucher toko yang masih aktif |
| `POST /discounts/validate` | Bearer + `access_pos`, `code` & `subtotal` | 200, detail voucher beserta `discount_amount` |
| `GET /customers` | Bearer + `access_pos`, `search`, `limit` | 200, daftar pelanggan toko & poin loyalitas |
| `POST /customers` | Bearer + `access_pos`, `name` (+ `phone`/`email`) | 201, pelanggan baru toko; 422 bila nomor HP duplikat |
| `GET /employees` | Bearer + `access_pos` | 200, daftar staf aktif beserta status PIN, registrasi wajah, dan status clock-in |
| `POST /attendance/pin` | Bearer + `access_pos`, `pin` (6 digit), `mode` (`in`\|`out`) | 201 clock-in / 200 clock-out record absensi staf |
| `POST /attendance/enroll-face` | Bearer + `access_pos`, `descriptor`, (`pin`\|`employee_id`) | 200, daftarkan template wajah staf untuk kiosk & mobile |
| `POST /attendance/face` | Bearer + `access_pos`, `mode` (`in`\|`out`), (`descriptor`\|`employee_id`) | 201 clock-in / 200 clock-out absensi wajah beserta `match_score` |

Token berlaku 12 jam. Server hanya menyimpan hash token SHA-256. Token kedaluwarsa, akun nonaktif, toko nonaktif, dan token akun yang telah pindah toko ditolak. Toko ditentukan dari identitas dan token, bukan `store_id` dari klien. Harga produk dikirim sebagai string desimal, tanpa harga pokok. Respons endpoint mobile memakai `Cache-Control: no-store`.

Katalog `/products` mengirim `barcode`, `variants` (id, nama, harga, stok), dan `modifiers` (id, nama, wajib, min/maks pilihan, `options` dengan id, nama, harga, `is_default`). `/store/settings` mengirim `tax_inclusive`, `tax_on_service_charge`, `cash_rounding`, `blind_shift_close`, `loyalty_point_value`, dan `loyalty_idr_per_point`.

Kasir mobile dapat membuka shift (`POST /shift/open`), mencatat kas masuk/keluar (`POST /shift/cash-log`), melihat ringkasan laci (`GET /shift/summary`), serta menutup shift (`POST /shift/close`), dan memakai pelanggan, poin loyalitas, voucher diskon, split payment, maupun cetak Bluetooth SPP langsung dari perangkat. `GET /orders` dipakai untuk riwayat dan cetak ulang struk.

## Checkout idempoten

`POST /orders/checkout` menerima kunci idempotensi 8–100 karakter (`A-Z a-z 0-9 . _ : -`) dari body `idempotency_key` atau header `Idempotency-Key`; bila keduanya diisi, isinya harus sama.

```json
{
  "idempotency_key": "b7e2c1a4-...-9f10",
  "items": [
    {"product_id": 12, "variant_id": null, "quantity": 2, "discount_amount": 0,
     "notes": "tanpa sambal", "modifiers": [{"modifier_option_id": 7}]}
  ],
  "order_type": "takeaway",
  "table_number": null,
  "customer_id": 4,
  "discount_id": null,
  "discount_amount": 0,
  "notes": null,
  "payments": [{"payment_method": "cash", "amount": 60000, "reference": null}]
}
```

- Harga, diskon, pajak, service charge, stok, dan loyalty dihitung server. `unit_price`, `subtotal`, dan `total` dari klien diabaikan. `payments[].amount` untuk tunai adalah uang diterima; kembalian ada di `data.change_amount`.
- Semua efek (order, item, pembayaran, pengurangan stok, kredit loyalty, shift) ditulis dalam satu transaksi. Gagal di tengah berarti tidak ada order dan stok utuh.
- `order_type`: `dine_in`, `takeaway`, `delivery`. `payment_method`: `cash`, `card`, `transfer`, `qris`, `other`.
- Kunci dicatat per **toko + akun**. Kunci sama dari akun atau toko lain adalah checkout terpisah.
- Replay kunci + payload sama mengembalikan `200` dengan `data` yang persis sama dan `meta.replayed: true`, tanpa order, stok, atau loyalty kedua. Replay tetap bekerja setelah shift ditutup atau token diganti, selama akun dan tokonya sama.
- Kunci sama dengan payload berbeda: `409`, `code: idempotency_key_reused`.
- Percobaan yang masih berjalan: `409`, `code: checkout_in_progress`; tunggu lalu ulangi.
- Percobaan gagal (stok kurang, pembayaran kurang, dll.) dapat diulang dengan kunci dan payload yang sama setelah penyebabnya hilang; jumlah percobaan tercatat di server. Untuk mengubah isi keranjang, pakai kunci baru.
- Klien wajib membuat kunci **sebelum** request pertama dan menyimpannya bersama keranjang lokal sampai menerima hasil final.

Respons sukses:

```json
{
  "data": {
    "id": 91, "order_number": "TRX-...", "status": "completed", "payment_status": "paid",
    "order_type": "takeaway", "table_number": null,
    "subtotal": 50000, "discount_amount": 0, "tax_amount": 0, "service_charge": 0,
    "total": 50000, "paid_amount": 50000, "change_amount": 10000,
    "customer": {"id": 4, "name": "Budi", "loyalty_points": 50},
    "items": [{"product_id": 12, "name": "Nasi Goreng Special", "quantity": 2,
               "unit_price": 25000, "discount_amount": 0, "subtotal": 50000,
               "notes": null, "modifiers": []}],
    "payments": [{"payment_method": "cash", "amount": 50000,
                  "tendered_amount": 60000, "reference": null}]
  },
  "meta": {"replayed": false}
}
```

Bila koneksi putus setelah commit, ulangi request yang sama dengan kunci yang sama; server memulihkan struk dari catatan idempotensi. Jangan membuat kunci baru karena itu berisiko menjual dua kali.

- `401` berarti autentikasi tidak valid.
- `403` berarti akun tidak memiliki izin POS.
- `422` menandakan input tidak valid, shift belum dibuka, stok kurang, atau pembayaran kurang.
- `429` menandakan pembatasan login, 5 percobaan per IP dan email per menit dengan batas 30 percobaan total per IP per menit. Checkout dibatasi 120 request per menit per akun.

`GET /auth/user` menyertakan `can_refund` (bool) yang menunjukkan apakah akun ini boleh melakukan refund dari perangkat. Aplikasi menyembunyikan aksi refund bila nilainya `false`; server tetap menolak dengan `403` bila dipaksa.

## Sinkronisasi Spesifikasi OpenAPI

Spesifikasi lengkap skema request/response tersedia di `docs/openapi.json` dan dijaga kesesuaiannya melalui `OpenApiContractTest`.

## Refund idempoten

`POST /orders/{id}/refund` menerima `reason` (3–255 karakter) dan kunci idempotensi dengan format yang sama seperti checkout, dari body `idempotency_key` atau header `Idempotency-Key`.

```json
{
  "idempotency_key": "m-refund-91-0c9f1a2b",
  "reason": "Barang rusak, pelanggan minta uang kembali"
}
```

- Order harus milik toko token dan sudah `paid`/`completed`; order toko lain `404`, order yang belum dibayar atau sudah direfund `422`.
- Efek refund (stok kembali, poin pelanggan dikoreksi, pembayaran dan order asal ditandai) dijalankan server dalam satu transaksi. Server tidak menerima nominal refund dari klien.
- Kunci dicatat per **toko + akun**; replay dengan alasan sama mengembalikan `200` dengan `meta.replayed: true` tanpa efek kedua.
- Kunci sama dengan alasan berbeda: `409`, `code: idempotency_key_reused`.
- Refund lain untuk order yang sama masih berjalan: `409`, `code: refund_in_progress`; tunggu lalu ulangi.
- Tanpa izin `refund_orders`: `403`. Alasan tidak valid: `422`.
- Batas: 60 request per menit per akun.
- Klien memakai kunci deterministik dari ID order dan alasan (mis. `m-refund-<id>-<hash alasan>`), sehingga menekan ulang tombol setelah koneksi putus memakai checkpoint yang sama.

Admin dapat memantau checkpoint macet dengan `php artisan wepos:monitor-checkpoints --minutes=5`, yang dijalankan penjadwal tiap lima menit dan membuat notifikasi `system` untuk checkout atau refund yang menggantung atau gagal berulang.
