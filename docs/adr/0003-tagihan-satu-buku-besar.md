# Satu buku besar piutang dengan satu penanggung jawab

Status: accepted

Setiap belanja yang belum dilunasi adalah baris piutang dengan tepat satu pemilik: seorang anggota atau satu bagian. Piutang satu pemilik dalam satu periode digabung menjadi Tagihan dan dilunasi sebagai satu kesatuan; koreksi dicatat sebagai baris penyesuaian baru, bukan perubahan nominal asli.

## Consequences

- `piutang` menyimpan referensi pemilik polimorfik (`user_id` atau `bagian_id`, tidak keduanya).
- Tagihan tidak disimpan sebagai tabel terpisah; identitasnya adalah (pemilik, periode) dan pelunasannya dicatat di `tagihan_pelunasan`.
- Laporan perorangan dan perkantoran dibaca dari buku besar yang sama.
- Koreksi memiliki jejak audit dan alasan.
