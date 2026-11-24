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

Token berlaku 12 jam. Server hanya menyimpan hash token SHA-256. Token kedaluwarsa, akun nonaktif, toko nonaktif, dan token akun yang telah pindah toko ditolak. Toko ditentukan dari identitas dan token, bukan `store_id` dari klien. Harga produk dikirim sebagai string desimal, tanpa harga pokok. Respons endpoint mobile memakai `Cache-Control: no-store`.

- `401` berarti autentikasi tidak valid.
- `403` berarti akun tidak memiliki izin POS.
- `422` menandakan input tidak valid.
- `429` menandakan pembatasan login, 5 percobaan per IP dan email per menit dengan batas 30 percobaan total per IP per menit.

Endpoint transaksi, shift, presensi, pelanggan, diskon, printer, dan laporan owner dari prototipe belum dirilis. Gunakan web untuk operasional.
