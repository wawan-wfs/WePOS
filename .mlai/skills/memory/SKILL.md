---
name: memory
description: "Cara menyimpan dan memakai memori proyek WePOS: fakta tahan lama di .mlai/memory, bukan catatan sesaat, tanpa rahasia."
---
## Skill: Memori proyek (memory)
Expects Vault: nothing.
1. Sebelum menggali ulang, periksa memori proyek (`.mlai/memory` di repo ini dan memori komputer). Fakta yang tercatat di sana lebih murah daripada membaca ulang kode.
2. Yang disimpan: cara menjalankan/menguji repo, konvensi yang disepakati, keputusan arsitektur beserta alasannya, letak sesuatu yang sulit ditemukan, dan koreksi dari pengguna. Satu fakta per entri, satu baris deskripsi, isi padat.
3. Yang tidak disimpan: kredensial, token, isi `.env`, data pelanggan, status sementara ("sedang deploy"), atau tebakan yang belum terbukti.
4. Format entri: nama pendek, satu baris deskripsi, lalu isi berisi fakta + perintah atau path yang bisa dipakai langsung.
5. Saat pengguna memberi fakta tahan lama, tawarkan menyimpannya lewat mekanisme memori aplikasi (proposal `.mlai/memory` yang disetujui pengguna); jangan mengedit file `.mlai` sendiri tanpa persetujuan.
6. Bila fakta lama bertentangan dengan kode sekarang, percayai kode, perbaiki entri memori, dan sebutkan di ringkasan.
7. Jangan menyimpan rahasia meski dalam bentuk terenkripsi atau disamarkan sebagian.
