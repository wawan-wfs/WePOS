---
name: graphify
description: "Petakan ulang kode WePOS secara cepat: inventaris rute, controller, model, halaman dan test, lalu sinkronkan docs/REPO_MAP.md."
---
## Skill: Graphify (graphify)
Expects Vault: nothing.
1. Peta hidup repo ada di `docs/REPO_MAP.md`. Pakai ini untuk menyegarkan peta, bukan membuat dokumen tandingan.
2. Inventaris dengan perintah yang sudah terbukti:
   - rute: `grep -n "Route::" backend/routes/web.php backend/routes/api.php`
   - controller: `ls backend/app/Http/Controllers backend/app/Http/Controllers/Mobile`
   - model: `ls backend/app/Models`
   - halaman: `find backend/resources/js/Pages -name "*.tsx"`
   - mobile: `find wepos_mobile/lib -type f -name "*.dart"`
   - test: `find backend/tests wepos_mobile/test -type f`
   - ukuran titik panas: `wc -l backend/app/Services/OrderService.php wepos_mobile/lib/screens/pos/pos_screen.dart`
3. Petakan alur, bukan hanya file: untuk setiap fitur catat rute → controller → service/model → halaman/widget → test. Fitur tanpa test ditandai.
4. Perbarui peta hanya bagian yang benar-benar berubah, dengan angka dari perintah di atas (jangan menebak). Hapus bagian yang sudah tidak benar.
5. Laporkan temuan struktural saat memetakan: file > 1.000 baris (`pos_screen.dart` 3.391), logika uang di luar `OrderService`, query tanpa `store_id`, halaman tanpa state kosong.
6. Setelah memperbarui, jalankan satu verifikasi yang relevan (test atau build) bila perubahan menyentuh kode; peta saja tidak butuh suite penuh.
