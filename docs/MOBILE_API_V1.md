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
| `GET /shift/current` | Bearer + `access_pos` | 200, `data.shift` shift milik akun atau `null` |

Token berlaku 12 jam. Server hanya menyimpan hash token SHA-256. Token kedaluwarsa, akun nonaktif, toko nonaktif, dan token akun yang telah pindah toko ditolak. Toko ditentukan dari identitas dan token, bukan `store_id` dari klien. Harga produk dikirim sebagai string desimal, tanpa harga pokok. Respons endpoint mobile memakai `Cache-Control: no-store`.

Katalog `/products` dan `/categories` kini juga mengirim `variants` (id, nama, harga, stok) dan `modifiers` (id, nama, wajib, min/maks pilihan, `options` dengan id, nama, harga, `is_default`) agar kasir mobile bisa memilih varian dan tambahan. `/store/settings` mengirim `settings.tax_inclusive` selain tarif pajak dan service charge.

`GET /shift/current` hanya membaca shift yang sudah dibuka di web, ditambah total penjualan dan jumlah transaksi berjalan. Membuka dan menutup shift tetap di web. `GET /orders` dipakai untuk riwayat dan rekonsiliasi perangkat.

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

Endpoint presensi, pelanggan, diskon, printer, refund/void, buka/tutup shift, dan laporan owner dari prototipe belum dirilis di mobile. Gunakan web untuk operasional tersebut.
