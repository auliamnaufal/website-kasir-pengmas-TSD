# Peran login terpisah dari keanggotaan

Status: accepted (amended 2026-11-27, issue #18; amended again 2026-12-16)

Satu tabel `users` menyimpan semua anggota; `role` (`admin`, `kasir`, `anggota`) hanya tingkat akses login, bukan status keanggotaan. Klien mengusulkan satu akun kasir bersama, tetapi itu membuat atribusi "dibuat oleh" tidak mungkin, jadi kami memilih akun per orang dan menerima beban pengelolaan kredensial.

## Amendemen (issue #18)

Satu tabel tetap dipakai, tetapi **tidak semua baris Anggota memiliki akses login**. Hanya `admin` dan `kasir` yang boleh login; baris `anggota` tetap menjadi sumber data untuk pembeli, Peminta, Tagihan, dan laporan, dan `users.password` bernilai `null`. Import dan pembuatan data Anggota tidak membuat kata sandi. Mempromosikan Anggota menjadi Kasir menerbitkan Kata Sandi Sementara pada akun yang sama, sehingga tidak ada data ganda.

## Amendemen 2026-12-16: Anggota dapat login

Amendemen issue #18 dibalik. Semua peran dapat login selama kata sandi sudah diterbitkan dan akun aktif. Peran `anggota` hanya melihat tagihan miliknya sendiri (`/tagihan-saya`, read-only); halaman tidak menerima id pemilik, jadi tidak ada jalur ke tagihan orang lain. Pembuatan data Anggota dan import kini menerbitkan Kata Sandi Sementara. Baris Anggota lama yang `password`-nya `null` memperolehnya lewat tombol "Terbitkan Sandi" atau import ulang.

## Consequences

- Kasir tidak dapat mengelola data anggota.
- Seorang kasir tetap dapat menjadi anggota dan memiliki tagihan.
- Akun `anggota` dapat login hanya jika kata sandi telah diterbitkan; tanpa itu login ditolak.
- Anggota tidak dapat membuka kasir, laporan, produk, atau tagihan orang lain.
- Mengubah peran tidak menghapus kata sandi; menonaktifkan akun (`is_active = false`) menutup akses login.
