# Rencana Implementasi Perubahan Aplikasi Kasir

Tanggal: 27 November 2026
Status: menunggu persetujuan
Basis kode: `main` (aplikasi produksi `https://kasir.kopkartirtasuci.com`)

Dokumen ini menerjemahkan hasil wawancara dengan klien menjadi perubahan skema, alur, dan urutan pekerjaan. Keputusan arsitektur yang sulit dibalik dicatat di `docs/adr/`; istilah domain di `GLOSSARY.md`.

## 1. Ringkasan

Lima kelompok perubahan:

1. **Identitas dan peran** — `admin`, `kasir`, `anggota`; login memakai Nomor Anggota; email opsional; nomor telepon; NIK opsional; `gaji` dihapus dari pemakaian.
2. **Audit** — setiap pembuatan/perubahan data mencatat pelaku; entitas dinonaktifkan, bukan dihapus.
3. **Tagihan** — satu buku besar piutang dengan pemilik `anggota` atau `bagian`; pelunasan per pemilik+periode; koreksi append-only.
4. **Persediaan** — batch penerimaan, kedaluwarsa, retur, penghapusan, opname, HPP dibekukan, Rekap Persediaan bulanan.
5. **Import/export** — karyawan, produk, dan laporan; simpan pinjam dan LHKK menunggu template klien.

## 2. Keputusan yang mengikat

| Keputusan | ADR |
|---|---|
| Peran login terpisah dari keanggotaan; akun per orang | `0001` |
| Nomor Anggota adalah identitas login; email opsional | `0002` |
| Satu buku besar piutang; Tagihan = piutang satu pemilik per periode; koreksi append-only | `0003` |
| Stok per batch penerimaan; FEFO; `quantity_in_stock` hanya cache | `0004` |
| Audit append-only; nonaktifkan, bukan hapus | `0005` |

## 3. Di luar lingkup sementara

- Kebijakan biaya FIFO penuh (batch sudah ada; polis biaya disederhanakan).
- Barang konsinyasi dan dua jenis stok.
- LHKK — menunggu template klien.
- Import dan koreksi simpan pinjam — menunggu template klien.
- Hutang/payable ke supplier, multi-cabang, notifikasi email/WhatsApp.
- Hosting, backup, dan serah terima akun Domainesia (dokumen operasional terpisah).

## 4. Peran, akun, dan kata sandi

### 4.1 Matriks peran

| Fitur | Admin | Kasir | Anggota |
|---|---|---|---|
| Kasir / POS | ya | ya | tidak |
| Produk, penerimaan, retur, penghapusan | ya | ya | tidak |
| Opname | ya | hitung | tidak |
| Persetujuan opname | ya | tidak | tidak |
| Tagihan: lihat, cetak, lunasi | ya | ya | hanya milik sendiri |
| Koreksi tagihan (penyesuaian) | ya | tidak | tidak |
| Simpan pinjam, kredit, simpanan | ya | ya | tidak |
| Karyawan: lihat | ya | baca saja | tidak |
| Karyawan: buat/ubah/nonaktifkan | ya | tidak | tidak |
| Bagian dan konfigurasi jabatan | ya | tidak | tidak |
| Import | ya | tidak | tidak |
| Export laporan | ya | ya | hanya tagihan sendiri |
| Audit log | ya | tidak | tidak |
| Ganti kata sandi sendiri | ya | ya | ya |

Catatan: koreksi tagihan adalah satu-satunya fitur finansial yang sengaja dibatasi ke admin meskipun kasir "memiliki semua fitur". Ini keputusan konservatif; ubah bila kasir memang perlu mengoreksi.

### 4.2 Skema `users`

Perubahan:

- `role` menjadi `enum('admin','kasir','anggota')`.
- `employee_id` diganti nama menjadi `nomor_anggota`; tetap unik, nullable untuk akun sistem, **diisi manual**, tidak dapat diubah setelah dibuat.
- `email` menjadi nullable dan unik (MySQL mengizinkan banyak `NULL`).
- Tambah `phone` nullable.
- `nik` tetap nullable dan unik; validasi tidak lagi wajib.
- Tambah `bagian_id` nullable, FK ke `bagian`, `onDelete('set null')`.
- Tambah `is_active` boolean default `true`.
- Tambah `must_change_password` boolean default `true`.
- Tambah `created_by` nullable, FK ke `users`, `onDelete('set null')`.
- `gaji` disembunyikan dari form dan tidak dipakai; kolom dihapus pada migrasi terpisah setelah backup.
- `password_reset_tokens` tidak dipakai (tidak ada reset via email); boleh dihapus pada pembersihan.

Backfill:

1. `admin` tetap `admin`.
2. Seluruh `karyawan` menjadi `kasir`.
3. `employee_id` yang ada disalin ke `nomor_anggota` tanpa perubahan (`EMP00001` tetap sah).
4. Akun baru/import default `anggota`.
5. `is_active = true`; `must_change_password = true` untuk akun baru/import.

### 4.3 Login dan kata sandi

- Login: `nomor_anggota` + password. Email tidak dipakai untuk login.
- Throttle: 5 percobaan/menit per kombinasi IP + nomor anggota.
- Setiap login berhasil/gagal dicatat di `audit_logs` (tanpa password).
- Halaman `Ganti Kata Sandi` untuk semua pengguna: password lama, password baru, konfirmasi; minimal 8 karakter; harus berbeda dari password lama.
- Akun yang dibuat/diimpor admin memiliki `must_change_password = true`; middleware memaksa redirect ke halaman ganti kata sandi sebelum mengakses halaman lain, kecuali logout dan halaman ganti kata sandi.
- Admin dapat mereset kata sandi ke kata sandi sementara baru; kata sandi lama tidak pernah ditampilkan.
- Import menghasilkan satu kata sandi sementara per baris dan file CSV sekali unduh.
- Tidak ada reset mandiri lewat email.

### 4.4 Otorisasi

- `RoleMiddleware` menerima beberapa peran: `role:admin,kasir`.
- Untuk data milik sendiri (tagihan anggota), gunakan policy, bukan middleware peran.
- Hapus gate `updateSalary` dan rute `karyawan.update-gaji-jabatan`.
- Redirect beranda: `admin` → dashboard, `kasir` → kasir, `anggota` → tagihan sendiri.
- Semua rute admin saat ini dibuka untuk `kasir` kecuali yang ada di matriks.

## 5. Audit

### 5.1 `audit_logs`

Kolom: `id`, `actor_id` (FK `users`, set null), `action`, `entity_type`, `entity_id` (string, nullable), `before` (json, nullable), `after` (json, nullable), `ip_address`, `user_agent`, `created_at`.

Aturan:

- Append-only: tidak ada rute update/delete.
- `before`/`after` tidak boleh memuat `password`, `remember_token`, token sesi, atau isi file.
- Index: `(entity_type, entity_id)`, `(actor_id, created_at)`, `(action, created_at)`.
- Halaman admin read-only dengan filter pelaku, aksi, entitas, dan tanggal.

### 5.2 `created_by`

Ditambahkan pada: `users`, `products`, `orders`, `payments`, `piutang`, `stock_receipts`, `stock_movements`, `returns`, `stock_opnames`, `tagihan_pelunasan`, `import_batches`.

Kolom lama yang sudah ada (`pinjaman.dibuat_oleh`, `simpanan.dibuat_oleh`, `pinjaman_angsuran.dibayar_oleh`, `kredit_angsuran.dibayar_oleh`) dilengkapi FK-nya. `kredit_barang.dibuat_oleh` diberi FK.

### 5.3 Peristiwa yang dicatat

Pembuatan/ubah/nonaktifkan karyawan, produk, bagian; login sukses/gagal; ganti/reset kata sandi; penjualan dan pembayaran; penerimaan barang; retur; penghapusan; opname dan persetujuannya; pelunasan tagihan; koreksi tagihan; import (nama file, hash, jumlah baris, gagal per baris).

### 5.4 Penghapusan

- `karyawan.destroy` diganti menjadi nonaktifkan.
- Produk yang pernah terjual tidak boleh dihapus; gunakan `is_active`.
- FK `order_details.product_id` yang sekarang `cascade` diubah menjadi `restrict` agar riwayat penjualan tidak hilang.
- FK `piutang.user_id` yang sekarang `cascade` diubah menjadi `restrict`; pemilik pindah ke `user_id`/`bagian_id` nullable.

## 6. Bagian dan tagihan

### 6.1 `bagian`

`id`, `nama` unik, `is_active`, `created_by`, timestamps. `users.bagian_id` menunjuk satu bagian utama. Daftar bagian dikelola admin dan disertakan dalam template import karyawan.

### 6.2 Piutang dan tagihan

- `piutang.user_id` menjadi nullable, `piutang.bagian_id` nullable; tepat satu terisi (check constraint + validasi aplikasi).
- `piutang.source_type` ditambah `penyesuaian`.
- `piutang.amount` boleh negatif untuk penyesuaian.
- Tambah `piutang.keterangan` dan `piutang.created_by`.
- Tambah `piutang.pelunasan_id` nullable, FK ke `tagihan_pelunasan`, set null.
- `piutang.period` tetap memakai konvensi 16–15 (`Piutang::periodFor`).

`tagihan_pelunasan`: `id`, `user_id` nullable, `bagian_id` nullable (XOR), `period`, `amount`, `method` (`tunai`/`transfer`), `paid_at`, `paid_by`, `note`, `created_by`, timestamps.

Tagihan bukan tabel baru: Tagihan = piutang satu pemilik pada satu periode, ditampilkan dan dilunasi sebagai satu kesatuan.

### 6.3 Alur kasir

- Metode `potong_gaji` tetap.
- Jika `potong_gaji`, kasir memilih pemilik tagihan:
  - **Anggota** → `piutang.user_id`, `orders.user_id` diisi.
  - **Bagian** → `piutang.bagian_id`, `orders.user_id` null, `diminta_oleh` wajib (teks bebas).
- `orders.created_by` dan `payments.created_by` diisi kasir yang memproses.
- Batas potong gaji berbasis gaji dihapus: `Piutang::sisaBatas`, `wouldExceedLimit`, dan pemanggilnya dihapus; daftar pegawai di kasir tidak lagi memfilter `gaji`.
- `cekKecukupanGaji` di `PinjamanService` dan `KreditService` dihapus; plafon simpan pinjam/kredit tetap dari config.
- `jabatan_configs.max_potongan_persen` dihapus dari UI; kolom menyusul saat `gaji` dihapus.
- `SimpanPinjamController::anggota()` dan `KreditController::anggota()` memakai seluruh anggota aktif, bukan `role=karyawan OR jabatan != null`.

### 6.4 Pelunasan dan koreksi

- Pelunasan dicatat satu kali per pemilik+periode; seluruh baris piutang terkait ditandai lunas dengan `pelunasan_id`, `settled_at`, `settled_by`.
- Koreksi adalah baris `piutang` baru (`source_type = penyesuaian`, nominal boleh negatif, `keterangan` wajib). Baris asli tidak diubah.
- Koreksi hanya admin.

### 6.5 Laporan tagihan

- Filter periode 16–15, pemilik (anggota/bagian), status.
- Kolom: pemilik, nomor anggota/bagian, periode, jumlah baris, total, status, tanggal pelunasan.
- Detail: tanggal, kasir, barang, qty, harga, total, peminta (untuk perkantoran).
- Export XLSX dan cetak.
- Anggota hanya melihat tagihan miliknya.

### 6.6 Kas minimal

Tambah `kas_transaksi`: `id`, `arah` (`masuk`/`keluar`), `amount`, `source_type`, `source_id`, `occurred_at`, `note`, `created_by`. Dipakai untuk penjualan tunai, pelunasan tunai, dan refund tunai. Ini fondasi LHKK, bukan LHKK.

## 7. Persediaan

### 7.1 Skema

`products`:

- `has_expiry` boolean default false.
- `expiry_warning_days` unsigned smallint default 30.
- `is_active` boolean default true.
- `created_by`.
- `quantity_in_stock` tetap ada sebagai cache; hanya boleh berubah lewat service pergerakan.

`stock_receipts`: `id`, `received_at`, `supplier_name` nullable, `note`, `created_by`, timestamps.

`product_batches`: `id`, `product_id` (restrict), `stock_receipt_id` (restrict), `expiry_date` nullable, `qty_received`, `qty_remaining`, `unit_cost` decimal(15,2), `received_at`, timestamps. Index `(product_id, expiry_date)`.

`stock_movements`: `id`, `product_id` (restrict), `batch_id` (restrict), `type` (`masuk`, `keluar`, `retur_anggota`, `retur_supplier`, `penghapusan`, `opname`), `qty` signed int, `unit_cost` decimal(15,2), `reason` nullable, `reference_type`, `reference_id`, `occurred_at`, `created_by`. Index `(product_id, occurred_at)`, `(batch_id, occurred_at)`, `(type, occurred_at)`.

`order_details`: tambah `unit_cost` decimal(15,2) nullable (HPP dibekukan); `unit_price` dan `payments.payment_amount` dilebarkan ke decimal(15,2).

`order_detail_batches`: `id`, `order_detail_id` (cascade), `batch_id` (restrict), `qty`, `unit_cost`. Mencatat batch yang dipakai per baris penjualan.

`returns`: `id`, `type` (`anggota`/`supplier`), `order_detail_id` nullable, `batch_id` nullable, `product_id`, `qty`, `condition` (`layak_jual`/`tidak_layak`), `refund_amount` nullable, `refund_method` (`tunai`/`transfer`/`tagihan`) nullable, `credit_note_ref` nullable, `reason`, `created_by`, `occurred_at`, timestamps.

`stock_opnames`: `id`, `period`, `status` (`draft`/`approved`), `created_by`, `approved_by`, `approved_at`, `note`, timestamps.

`stock_opname_lines`: `id`, `stock_opname_id` (cascade), `product_id`, `batch_id` nullable, `system_qty`, `counted_qty`, `difference`.

### 7.2 Alur

- Penerimaan barang membuat `stock_receipts` + satu atau lebih `product_batches` + movement `masuk`.
- Penjualan mengonsumsi batch FEFO: `expiry_date` terdekat lebih dulu, `NULL` terakhir, lalu `received_at`.
- Jika stok batch tidak cukup, penjualan ditolak; tidak ada stok negatif.
- HPP baris = total biaya batch terpakai; disimpan di `order_details.unit_cost`.
- `quantity_in_stock` diperbarui dalam transaksi yang sama dengan movement.
- Stok tidak lagi diedit langsung dari halaman produk. Tombol tambah/kurang menjadi penerimaan, penghapusan, atau opname dengan alasan wajib.
- Produk baru dengan stok awal membuat batch saldo awal.
- Snapshot saldo awal saat go-live: satu batch per produk, `expiry_date` null bila tidak diketahui, `unit_cost` = `harga_beli` saat itu.

### 7.3 Retur dan penghapusan

- Retur anggota wajib menunjuk baris penjualan asal; qty tidak boleh melebihi sisa yang belum diretur.
- Barang layak jual kembali ke batch asal; tidak layak menjadi `penghapusan`.
- Jika penjualan asal `potong_gaji`, buat penyesuaian piutang negatif; jika tunai/QRIS, catat refund dan `kas_transaksi` keluar untuk tunai.
- Retur supplier mengurangi batch dan mencatat `credit_note_ref`; belum ada modul hutang supplier.
- Penghapusan barang kedaluwarsa/rusak = movement `penghapusan` + alasan; nilainya masuk kerugian persediaan.
- Kasir boleh memproses retur/penghapusan dengan alasan wajib; admin dapat membatalkan/mengoreksi dengan alasan.

### 7.4 Opname

- Bulanan; kasir menghitung, admin menyetujui.
- Saat disetujui, selisih diposting sebagai movement `opname`.
- Opname yang belum disetujui tidak mengubah stok.

### 7.5 Laporan

Harian: penjualan per metode, laba (HPP dibekukan), tagihan baru, pelunasan, retur, penghapusan, barang jatuh tempo ≤ `expiry_warning_days`.

Bulanan / Rekap Persediaan:

| Bagian | Isi |
|---|---|
| Ringkasan | nilai stok awal/akhir, masuk, keluar, retur, penghapusan, kerugian |
| Per produk | stok awal, masuk, keluar, retur, penghapusan, stok akhir, nilai |
| Kedaluwarsa | produk, batch, tanggal, sisa qty, nilai, hari tersisa, status |
| Retur | tanggal, produk, qty, jenis, alasan, kondisi, nilai, dampak tagihan |
| Kerugian | penghapusan + retur tidak layak jual, per kategori |

Kolom stok fisik dan stok layak jual dibedakan. Export XLSX dan cetak.

## 8. Import dan export

Pustaka: `phpoffice/phpspreadsheet` untuk XLSX/CSV. Batas unggah server saat ini 2 MB per file; file lebih besar harus dipecah.

Prinsip:

- Template tetap per entitas; tidak ada pemetaan kolom bebas.
- Validasi baris per baris, tampilkan kesalahan sebelum menyimpan (dry-run).
- Simpan all-or-nothing dalam satu transaksi.
- Laporan kesalahan CSV per baris.
- Setiap import dicatat di `import_batches` (tipe, nama file, hash, jumlah baris, gagal, created_by).

### 8.1 Import karyawan (admin)

Kolom: `nomor_anggota` (wajib, unik), `nama`, `peran` (opsional, default `anggota`), `bagian`, `jabatan`, `phone`, `email` (opsional), `nik` (opsional), `is_active`.

- Kata sandi sementara dibuat per baris; CSV hasil unduh sekali.
- `must_change_password = true`.
- Upsert berdasarkan `nomor_anggota`; tidak mengubah kata sandi yang sudah ada.

### 8.2 Import produk (admin)

Kolom: `nama_produk`, `kategori`, `harga_beli`, `harga_jual`, `has_expiry`, `opening_qty`, `expiry_date` (opsional), `deskripsi`.

- Upsert berdasarkan nama produk (case-insensitive).
- Kategori dicocokkan case-insensitive; dibuat bila belum ada dan dicatat di laporan import.
- `opening_qty` membuat penerimaan/batch baru, bukan menimpa stok.
- Produk dengan `has_expiry = true` tanpa tanggal masuk bucket "tanpa kedaluwarsa".

### 8.3 Export

- Laporan harian, bulanan, tagihan, Rekap Persediaan: XLSX + cetak.
- Anggota: hanya tagihan miliknya.
- Import laporan tidak didukung; laporan hanya diekspor.

## 9. Simpan pinjam dan LHKK (tertunda)

- Import saldo awal pinjaman/simpanan lama: menunggu template klien. Rancangan: satu kali cutover, saldo awal per anggota, jadwal angsuran dihasilkan dari sisa pokok bila riwayat angsuran tidak tersedia, pinjaman impor tidak ikut kompensasi otomatis.
- Koreksi nominal/tenor: edit sebelum angsuran pertama, void + buat ulang setelah ada pembayaran, dengan alasan dan audit.
- LHKK: menunggu template. `kas_transaksi` disiapkan agar tidak perlu menulis ulang sumber data kas.

## 10. Urutan implementasi dan issue

| # | Issue | Bergantung | Kriteria terima |
|---:|---|---|---|
| 1 | Skema identitas dan peran | — | Migrasi `role`, `nomor_anggota`, `email` nullable, `phone`, `nik` opsional, `bagian_id`, `is_active`, `must_change_password`, `created_by`; backfill; tes lama diperbarui |
| 2 | Fondasi audit | 1 | `audit_logs`, `created_by`, redaksi rahasia, halaman admin, event login |
| 3 | Login dan kata sandi | 1, 2 | Login nomor anggota, throttle, ganti kata sandi, paksa ganti, reset admin, audit |
| 4 | Otorisasi peran | 1, 3 | Middleware variadik, policy, matriks rute, redirect beranda, hapus gate gaji |
| 5 | Master bagian | 1 | Tabel/CRUD bagian, `users.bagian_id`, kolom import |
| 6 | Skema tagihan | 1, 2, 5 | Pemilik XOR, `tagihan_pelunasan`, `penyesuaian`, hapus batas gaji, daftar anggota |
| 7 | Alur kasir potong gaji | 6 | Pemilih pemilik, `diminta_oleh`, `created_by` kasir, validasi, struk |
| 8 | Pelunasan dan laporan tagihan | 6, 7 | Pelunasan per pemilik+periode, laporan, export, tampilan anggota |
| 9 | Kas minimal | 4, 6 | `kas_transaksi`; penjualan tunai, pelunasan tunai, refund tunai |
| 10 | Skema persediaan | 2 | Produk flags, penerimaan, batch, movement, `order_detail_batches`, HPP, snapshot awal, nonaktifkan |
| 11 | Alur persediaan | 10 | Penerimaan, FEFO, retur, penghapusan, hapus edit stok langsung |
| 12 | Opname | 10, 11 | Draft, hitung, persetujuan admin, posting movement |
| 13 | Rekap persediaan dan kerugian | 10, 11, 12 | Rekap harian/bulanan, aging kedaluwarsa, kerugian, export/cetak |
| 14 | Import karyawan | 2, 3, 5 | Template, dry-run, kata sandi sementara, audit |
| 15 | Import produk | 2, 10 | Template, dry-run, batch awal, audit |
| 16 | Export laporan | 8, 9, 13 | XLSX + cetak untuk harian, bulanan, tagihan, persediaan |
| 17 | Import dan koreksi simpan pinjam | template klien | Tertunda |
| 18 | LHKK | template klien | Tertunda |

Urutan rilis yang disarankan: 1 → 2 → 3/4/5 → 6 → 7/8/9 → 10 → 11/12/13 → 14/15/16. Issue 17–18 setelah template diterima.

## 11. Migrasi dan rollback

1. Backup database dan file sebelum migrasi.
2. Deploy skema + kode dengan `gaji` disembunyikan (kolom belum dihapus).
3. Backfill peran, `nomor_anggota`, `bagian`, dan saldo awal.
4. UAT per peran: admin, kasir, anggota.
5. Setelah satu rilis stabil dan backup terverifikasi, hapus kolom `gaji`, `max_potongan_persen`, dan `password_reset_tokens`.
6. Rollback: `migrate:rollback` + restore backup. Data baru di tabel baru akan hilang pada rollback; restore backup adalah jalur utama.

Catatan migrasi MySQL:

- Perubahan enum `role`: perluas enum ke empat nilai, update `karyawan` → `kasir`, lalu sempitkan ke tiga nilai.
- `email` nullable: ubah kolom tanpa menghapus index unik.
- Rename `employee_id` → `nomor_anggota`: satu migrasi rename, lalu perbarui semua referensi kode, view, dan tes.
- FK cascade pada `piutang.user_id` dan `order_details.product_id` harus dilepas dan dipasang ulang sebagai `restrict`.

## 12. Pengujian

Tes baru:

- Matriks peran per rute; anggota tidak bisa membuka kasir/laporan toko.
- Login throttle; paksa ganti kata sandi; reset admin; audit tanpa rahasia.
- Pemilik tagihan XOR; pelunasan per periode; koreksi append-only; saldo tidak berubah saat baris asli diedit (tidak ada edit).
- FEFO: batch terdekat kedaluwarsa terpakai lebih dulu; HPP benar; stok tidak negatif.
- Retur: qty melebihi sisa ditolak; retur potong gaji mengurangi tagihan; retur tidak layak menjadi kerugian.
- Opname: draft tidak mengubah stok; approval memposting selisih.
- Import: dry-run tanpa menulis; all-or-nothing; laporan baris gagal.
- Export: isi kolom dan filter sesuai periode.

Tes lama yang harus diperbarui: `EmployeeMasterTest`, `PiutangTest`, `PiutangTandaiLunasTest`, `KasirPotongGajiUiTest`, `KasirPaymentTest`, `UpdateGajiJabatanAuthorizationTest`, `SimpanPinjamTest`, `KreditTest`.

## 13. Risiko

- **`gaji` dihapus sebelum kode bersih** → seluruh pengajuan pinjaman/kredit ditolak dan daftar pegawai kasir kosong. Urutan: hapus pemakaian dulu, drop kolom terakhir.
- **Hapus karyawan/produk** → riwayat tagihan/penjualan hilang karena cascade. Nonaktifkan.
- **Stok langsung diedit** → ledger dan laporan menyimpang. Semua perubahan lewat movement.
- **Data lama tanpa batch/kedaluwarsa** → rekap dimulai saat go-live; saldo awal masuk bucket tanpa kedaluwarsa.
- **Email nullable** → rute yang memakai `{email}` (mis. `karyawan.destroy`) harus diganti ke `{user}`.
- **Import besar** → batas unggah 2 MB; file harus dipecah.
- **Laba historis** → tanpa HPP dibekukan, mengubah harga beli mengubah laba lama.

## 14. Input yang masih ditunggu

- Template import dan koreksi simpan pinjam.
- Template LHKK.
- Template import karyawan dan produk (field final).
- Daftar bagian dan daftar anggota awal.
- Data stok awal dan tanggal kedaluwarsa yang diketahui.
- Tanggal cutover go-live.
- Keputusan operasional hosting/backup dan serah terima akun.
