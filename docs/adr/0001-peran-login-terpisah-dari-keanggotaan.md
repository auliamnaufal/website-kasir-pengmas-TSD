# Peran login terpisah dari keanggotaan

Status: accepted (amended 2026-11-27, issue #18)

Satu tabel `users` menyimpan semua anggota; `role` (`admin`, `kasir`, `anggota`) hanya tingkat akses login, bukan status keanggotaan. Klien mengusulkan satu akun kasir bersama, tetapi itu membuat atribusi "dibuat oleh" tidak mungkin, jadi kami memilih akun per orang dan menerima beban pengelolaan kredensial.

## Amendemen (issue #18)

Satu tabel tetap dipakai, tetapi **tidak semua baris Anggota memiliki akses login**. Hanya `admin` dan `kasir` yang boleh login; baris `anggota` tetap menjadi sumber data untuk pembeli, Peminta, Tagihan, dan laporan, dan `users.password` bernilai `null`. Import dan pembuatan data Anggota tidak membuat kata sandi. Mempromosikan Anggota menjadi Kasir menerbitkan Kata Sandi Sementara pada akun yang sama, sehingga tidak ada data ganda.

## Consequences

- Kasir tidak dapat mengelola data anggota.
- Seorang kasir tetap dapat menjadi anggota dan memiliki tagihan.
- Akun `anggota` tidak dapat login meskipun barisnya aktif.
- Menurunkan peran menjadi Anggota menghapus kredensial login tanpa menghapus riwayat.
