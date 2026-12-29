# Kopkar Tirta Suci — Kasir

Aplikasi kasir, persediaan, dan simpan pinjam untuk Koperasi Karyawan Tirta Suci (Universitas Airlangga).

## Language

### People and access

**Anggota**:
Pegawai koperasi yang terdaftar sebagai anggota; setiap pegawai adalah anggota dan dapat memiliki tagihan, terlepas dari peran loginnya. Anggota biasa dapat login untuk melihat tagihannya sendiri.
_Avoid_: Karyawan, pegawai, user

**Admin**:
Peran login dengan kewenangan penuh, termasuk pengelolaan data anggota dan konfigurasi.
_Avoid_: Superuser, owner

**Kasir**:
Peran login untuk operasional harian; bukan status keanggotaan.
_Avoid_: Pegawai, anggota

**NDP (Nomor Daftar Pegawai)**:
Identitas unik anggota yang diinput manual dan menjadi identitas login (disimpan di kolom `nomor_anggota`).
_Avoid_: Employee ID, NIK, username, nomor anggota

**Kata Sandi Sementara**:
Kata sandi yang diberikan admin saat akun dibuat dan wajib diganti pada login pertama.
_Avoid_: Password default, password awal

**Bagian**:
Unit organisasi tempat pegawai bertugas dan penanggung jawab tagihan perkantoran.
_Avoid_: Departemen, divisi, unit kerja

### Money

**Potong Gaji**:
Cara pembayaran yang menagihkan nilai belanja melalui pemotongan gaji bulanan, bukan pembayaran tunai di kasir.
_Avoid_: Kredit, bon

**Piutang**:
Satu baris buku besar untuk nilai yang belum dilunasi oleh seorang anggota atau satu bagian.
_Avoid_: Hutang

**Tagihan**:
Kumpulan piutang satu penanggung jawab pada satu periode yang ditagihkan dan dilunasi sebagai satu kesatuan.
_Avoid_: Invoice, bill

**Tagihan Perorangan**:
Tagihan yang penanggung jawabnya seorang anggota.
_Avoid_: Tagihan anggota, tagihan karyawan

**Tagihan Perkantoran**:
Tagihan yang penanggung jawabnya satu bagian, bukan pegawai yang mengambil barang.
_Avoid_: Tagihan kantor, tagihan divisi

**Penyesuaian**:
Baris piutang baru yang mengoreksi nilai tagihan tanpa mengubah baris asli.
_Avoid_: Edit, koreksi nominal

**Pelunasan Tagihan**:
Pembayaran satu periode tagihan milik satu penanggung jawab.
_Avoid_: Settlement, pembayaran

### Procurement

**Peminta**:
Orang yang mengajukan pembelian perkantoran, terpisah dari bagian yang menjadi pemilik tagihan.
_Avoid_: Requester, pemesan

### Inventory

**Batch**:
Sekumpulan barang dari satu penerimaan dengan harga beli dan tanggal kedaluwarsa yang sama.
_Avoid_: Lot, stok

**Kedaluwarsa**:
Batas tanggal barang layak dijual; melekat pada batch, bukan pada produk.
_Avoid_: Expired, rusak

**Retur**:
Pengembalian barang, baik dari anggota ke koperasi maupun dari koperasi ke supplier.
_Avoid_: Batal, refund

**Penghapusan**:
Pengeluaran barang dari stok layak jual karena kedaluwarsa atau rusak; nilainya dicatat sebagai kerugian persediaan.
_Avoid_: Write-off, hapus buku

**Kerugian Persediaan**:
Nilai barang yang dihapus karena kedaluwarsa atau rusak.
_Avoid_: Loss, susut

**Opname**:
Penghitungan fisik stok untuk menyesuaikan catatan persediaan.
_Avoid_: Stock opname, stocktake

**Rekap Persediaan**:
Laporan pergerakan barang per periode: stok awal, masuk, keluar, retur, penghapusan, dan stok akhir.
_Avoid_: Laporan stok, laporan produk
