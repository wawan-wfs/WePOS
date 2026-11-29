---
name: ui-ux-pro-max
description: "Standar UI/UX WePOS: token di app.css, kepadatan layar kasir, state lengkap, aksesibilitas, dan audit visual 360/768/1280 px."
---
## Skill: UI/UX WePOS (ui-ux-pro-max)
Expects Vault: nothing.
1. Arah desain saat ini adalah "dark-first glassmorphism, aksen indigo". Sebelum menambah layar, pakai token yang ada di `backend/resources/css/app.css` (`--bg`, `--surface`, `--text`, `--muted`, `--accent`, `--border`, radius, shadow). Tidak ada hex atau `text-[13px]` lepas di halaman baru.
2. Bila menyentuh layar yang terlihat generik, usulkan penyederhanaan: permukaan solid dengan satu aksen, kontras teks minimal 4,5:1, angka tabular untuk uang (`tabular-nums`), garis tipis sebagai pemisah, bukan bayangan bertumpuk.
3. Layar kasir adalah prioritas kepadatan, bukan dekorasi: target sentuh minimal 44 px, kolom uang rata kanan, total selalu terlihat tanpa perlu scroll, satu aksi utama (Bayar). Keyboard wajib bisa menyelesaikan alur jual tanpa mouse.
4. Setiap tampilan data wajib punya empat state: memuat (skeleton seukuran konten), kosong (satu kalimat + langkah berikutnya), galat (pesan spesifik + tombol coba lagi), isi panjang (pagination atau virtualisasi, bukan scroll tak berujung).
5. Form: validasi sebaris saat blur, pertahankan isian pengguna saat gagal, tampilkan rupiah terformat, jangan reset form setelah error.
6. Motion 120–240 ms umpan balik, 240–400 ms perubahan layout, hanya `transform`/`opacity`, dan selalu ada fallback `prefers-reduced-motion` (repo sudah punya `hooks/useMotion.ts`).
7. Flutter mengikuti aturan yang sama dengan widget/tema sendiri di `lib/config/theme.dart`; jangan menyalin angka dari CSS, padankan peran tokennya.
8. Selesai berarti sudah dilihat di browser 360 px dan 1280 px: tanpa scroll horizontal, tanpa teks terpotong, fokus terlihat, kontras terbaca. Bila alat browser tidak tersedia, tulis "belum diverifikasi visual".
