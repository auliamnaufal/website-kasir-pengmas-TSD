# Audit append-only dan nonaktifkan, bukan hapus

Status: accepted

Setiap perubahan data dicatat di `audit_logs` yang hanya bisa ditambah, dengan nilai sebelum/sesudah tanpa field sensitif, dan hanya admin yang dapat membacanya. Karena riwayat tagihan dan simpanan memakai foreign key cascade, pegawai dan produk tidak pernah dihapus keras, hanya dinonaktifkan.

## Consequences

- Tidak ada penghapusan pegawai/produk dari aplikasi; gunakan status nonaktif.
- Log tidak dapat diedit atau dihapus dari aplikasi.
- Impor mencatat nama file, hash, jumlah baris, dan kegagalan per baris.
