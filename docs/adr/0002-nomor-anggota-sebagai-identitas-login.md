# NDP (Nomor Daftar Pegawai) sebagai identitas login

Status: accepted

Login memakai NDP (Nomor Daftar Pegawai) yang diinput manual dan tidak dapat diubah, karena email hanya data kontak opsional. Di skema basis data, nilai ini disimpan pada kolom `nomor_anggota`. Admin membuat dan mereset password; tidak ada reset mandiri lewat email.

## Consequences

- NDP tidak boleh berubah setelah dibuat.
- Reset password adalah prosedur manual oleh admin.
- Pengguna dapat mengganti password sendiri setelah login.
- Akun yang dibuat atau diimpor admin wajib mengganti kata sandi sementara pada login pertama.
