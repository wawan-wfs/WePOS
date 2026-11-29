---
name: unslop
description: "Buang 'AI slop' dari kode dan teks WePOS: copy jujur tanpa buzzword, komponen tanpa dekorasi berlebih, komentar yang menjelaskan alasan."
---
## Skill: Unslop (unslop)
Expects Vault: nothing.
1. Copy harus jujur dan spesifik. Dilarang: "Seamless", "Elevate", "Unlock", "Revolutionize", "Supercharge", "Next-generation", "solusi terbaik", tanda seru, dan klaim tanpa angka. Ganti dengan angka nyata dari produk (jumlah transaksi, waktu sinkron, jumlah produk) atau hapus.
2. Setiap paragraf pemasaran harus punya satu klaim yang bisa diperiksa di repo atau di layar. Kalau tidak bisa, itu dekorasi.
3. Bahasa mengikuti pengguna: UI WePOS berbahasa Indonesia; istilah teknis yang sudah lazim (shift, refund, stok opname) tidak diterjemahkan paksa.
4. Di UI, satu aksen dan satu CTA utama per layar. Hapus gradient dekoratif, glow, ikon besar tanpa fungsi, badge "AI-powered", dan animasi yang tidak memberi umpan balik.
5. Di kode, hapus komentar yang menceritakan apa yang baris sudah katakan ("// loop produk", "// simpan"). Pertahankan komentar yang menyebut alasan, aturan bisnis atau jebakan (mis. kenapa stok dipotong saat lunas, bukan saat order dibuat).
6. Tanpa komponen/mock palsu di kode produksi. Data contoh hanya di file fixtures bernama jelas, dan sebutkan di ringkasan.
7. Sebelum selesai: baca ulang diff dan hapus satu hal per bagian yang tidak dibutuhkan pengguna. Diff lebih pendek selalu menang bila perilakunya sama.
