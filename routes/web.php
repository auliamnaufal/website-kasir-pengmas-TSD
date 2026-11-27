<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BagianController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\JabatanConfigController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\KreditController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PersediaanController;
use App\Http\Controllers\PiutangController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\SimpananController;
use App\Http\Controllers\SimpanPinjamController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\TagihanController;
use App\Models\Bagian;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/', [AuthController::class, 'login'])->name('login.submit');
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Self-service password change stays reachable while must_change_password is set.
Route::middleware('auth')->group(function () {
    Route::get('/kata-sandi', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/kata-sandi', [PasswordController::class, 'update'])->name('password.update');
});

Route::middleware(['auth', 'password.changed'])->group(function () {

    // Every role can read their own tagihan.
    Route::get('/tagihan-saya', [PiutangController::class, 'mine'])->name('tagihan-saya');

    Route::middleware(['role:admin,kasir'])->group(function () {
        Route::get('/kasir', function () {
            $periode = \App\Models\Piutang::periodFor(now());
            $anggotaPotongGaji = \App\Models\User::with('bagian')
                ->aktif()
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'user_id' => $u->user_id,
                    'nama' => $u->name,
                    'nomor_anggota' => $u->nomor_anggota,
                    'jabatan' => $u->jabatan,
                    'bagian' => $u->bagian?->nama,
                ]);

            $bagianPotongGaji = Bagian::where('is_active', true)->orderBy('nama')->get();

            return view('contents.kasir', compact('anggotaPotongGaji', 'bagianPotongGaji', 'periode'));
        })->name('kasir.index');

        Route::get('/search-products', [KasirController::class, 'search'])->name('kasir.search');
        Route::post('/kasir/proses-pembayaran', [KasirController::class, 'prosesPembayaran'])->name('kasir.prosespembayaran');
        Route::post('/kasir/cetak-struk', [KasirController::class, 'cetakStruk'])->name('kasir.cetakstruk');

        Route::prefix('kelola')->group(function () {
            // Manajemen produk: admin dan kasir.
            Route::get('/produk', [ProductController::class, 'index'])->name('products.index');
            Route::post('/produk', [ProductController::class, 'store'])->name('products.store');
            Route::put('/produk/{id}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('/produk/{id}/nonaktifkan', [ProductController::class, 'nonaktifkan'])->name('products.nonaktifkan');
            Route::post('/produk/category', [ProductController::class, 'storeCategory'])->name('products.category.store');
            Route::get('/produk/search', [ProductController::class, 'search'])->name('products.search');
            Route::post('/produk/{id}/terima-stok', [ProductController::class, 'terimaStok'])->name('products.terimaStok');
            Route::post('/produk/{id}/hapus-stok', [ProductController::class, 'hapusStok'])->name('products.hapusStok');
            Route::post('/produk/print-barcode', [ProductController::class, 'printBarcode'])->name('products.printBarcode');
            Route::delete('/produk/category/{category_id}', [ProductController::class, 'destroyCategory'])->name('products.category.destroy');
        });
    });

    // Current admin URL space: operational pages are shared with kasir, as per
    // the role matrix (§4.1). Employee read access is read-only for kasir.
    Route::middleware(['role:admin,kasir'])->prefix('admin')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('/laporan-bulanan', [DashboardController::class, 'monthlyReport'])->name('admin.monthlyreport');
        Route::get('/laporan-harian/export', [DashboardController::class, 'exportHarian'])->name('admin.dashboard.export');
        Route::get('/laporan-bulanan/export', [DashboardController::class, 'exportBulanan'])->name('admin.monthlyreport.export');
        Route::get('/produk-terlaris', [DashboardController::class, 'getProdukTerlaris'])->name('dashboard.produkTerlaris');
        Route::put('/piutang/{piutang}/tandai-lunas', [PiutangController::class, 'tandaiLunas'])->name('piutang.tandai-lunas');

        Route::get('/karyawan', [KaryawanController::class, 'index'])->name('karyawan.index');

        // Persediaan: penerimaan/penghapusan ada di halaman produk, retur,
        // opname, dan rekap di sini (spec §7).
        Route::get('/retur', [ReturnController::class, 'index'])->name('retur.index');
        Route::post('/retur/anggota', [ReturnController::class, 'storeAnggota'])->name('retur.anggota');
        Route::post('/retur/supplier', [ReturnController::class, 'storeSupplier'])->name('retur.supplier');

        Route::get('/opname', [StockOpnameController::class, 'index'])->name('opname.index');
        Route::post('/opname', [StockOpnameController::class, 'store'])->name('opname.store');
        Route::get('/opname/{opname}', [StockOpnameController::class, 'show'])->whereNumber('opname')->name('opname.show');
        Route::post('/opname/{opname}/hitung', [StockOpnameController::class, 'save'])->whereNumber('opname')->name('opname.hitung');

        Route::get('/persediaan', [PersediaanController::class, 'harian'])->name('persediaan.harian');
        Route::get('/persediaan/harian/export', [PersediaanController::class, 'harianExport'])->name('persediaan.harian.export');
        Route::get('/persediaan/rekap', [PersediaanController::class, 'rekap'])->name('persediaan.rekap');
        Route::get('/persediaan/export', [PersediaanController::class, 'export'])->name('persediaan.export');

        // Tagihan: laporan per pemilik+periode, detail, dan pelunasan (spec §6.4–6.5).
        Route::get('/tagihan', [TagihanController::class, 'index'])->name('tagihan.index');
        Route::get('/tagihan/export', [TagihanController::class, 'export'])->name('tagihan.export');
        Route::get('/tagihan/detail', [TagihanController::class, 'detail'])->name('tagihan.detail');
        Route::post('/tagihan/pelunasan', [TagihanController::class, 'pelunasan'])->name('tagihan.pelunasan');

        // Unit Simpan Pinjam (P2 / issue #1)
        Route::get('/simpan-pinjam', [SimpanPinjamController::class, 'index'])->name('simpan-pinjam.index');
        Route::post('/simpan-pinjam', [SimpanPinjamController::class, 'store'])->name('simpan-pinjam.store');
        Route::get('/simpan-pinjam/laporan', [SimpanPinjamController::class, 'laporan'])->name('simpan-pinjam.laporan');
        Route::get('/simpan-pinjam/{pinjaman}', [SimpanPinjamController::class, 'show'])->whereNumber('pinjaman')->name('simpan-pinjam.show');
        Route::post('/simpan-pinjam/{pinjaman}/pelunasan', [SimpanPinjamController::class, 'lunasi'])->whereNumber('pinjaman')->name('simpan-pinjam.lunasi');
        Route::get('/simpan-pinjam/{pinjaman}/invoice', [SimpanPinjamController::class, 'invoice'])->whereNumber('pinjaman')->name('simpan-pinjam.invoice');
        Route::post('/simpan-pinjam/angsuran/{angsuran}/bayar', [SimpanPinjamController::class, 'bayarAngsuran'])->name('simpan-pinjam.bayar-angsuran');
        // Unit Kredit Pertokoan (P3 / issue #2)
        Route::get('/kredit', [KreditController::class, 'index'])->name('kredit.index');
        Route::post('/kredit', [KreditController::class, 'store'])->name('kredit.store');
        Route::get('/kredit/laporan', [KreditController::class, 'laporan'])->name('kredit.laporan');
        Route::get('/kredit/{kredit}', [KreditController::class, 'show'])->whereNumber('kredit')->name('kredit.show');
        Route::post('/kredit/{kredit}/pelunasan', [KreditController::class, 'lunasi'])->whereNumber('kredit')->name('kredit.lunasi');
        Route::get('/kredit/{kredit}/invoice', [KreditController::class, 'invoice'])->whereNumber('kredit')->name('kredit.invoice');
        Route::post('/kredit/angsuran/{angsuran}/bayar', [KreditController::class, 'bayarAngsuran'])->name('kredit.bayar-angsuran');

        Route::get('/simpanan', [SimpananController::class, 'index'])->name('simpanan.index');
        Route::post('/simpanan/wajib', [SimpananController::class, 'generateWajib'])->name('simpanan.generate-wajib');
        Route::post('/simpanan/sukarela', [SimpananController::class, 'storeSukarela'])->name('simpanan.sukarela');
    });

    // Admin-only management (matrix §4.1).
    Route::middleware(['role:admin'])->prefix('admin')->group(function () {
        Route::get('/karyawan/create', [KaryawanController::class, 'create'])->name('karyawan.create');
        Route::post('/karyawan', [KaryawanController::class, 'store'])->name('karyawan.store');
        Route::put('/karyawan/{karyawan}', [KaryawanController::class, 'update'])->name('karyawan.update');
        Route::patch('/karyawan/{karyawan}/nonaktifkan', [KaryawanController::class, 'nonaktifkan'])->name('karyawan.nonaktifkan');
        Route::post('/karyawan/{karyawan}/reset-password', [KaryawanController::class, 'resetPassword'])->name('karyawan.reset-password');

        Route::get('/jabatan-config', [JabatanConfigController::class, 'index'])->name('jabatan-config.index');
        Route::put('/jabatan-config/{jabatanConfig}', [JabatanConfigController::class, 'update'])->name('jabatan-config.update');

        Route::get('/bagian', [BagianController::class, 'index'])->name('bagian.index');
        Route::post('/bagian', [BagianController::class, 'store'])->name('bagian.store');
        Route::put('/bagian/{bagian}', [BagianController::class, 'update'])->name('bagian.update');

        Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');

        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/template/{type}', [ImportController::class, 'template'])->name('import.template');
        Route::post('/import/karyawan', [ImportController::class, 'employees'])->name('import.karyawan');
        Route::post('/import/produk', [ImportController::class, 'products'])->name('import.produk');
        Route::get('/import/errors/{batch}', [ImportController::class, 'errors'])->whereNumber('batch')->name('import.errors');
        Route::get('/import/passwords', [ImportController::class, 'passwords'])->name('import.passwords');

        Route::post('/tagihan/penyesuaian', [TagihanController::class, 'penyesuaian'])->name('tagihan.penyesuaian');
        Route::post('/retur/{return}/batalkan', [ReturnController::class, 'cancel'])->whereNumber('return')->name('retur.batalkan');
        Route::post('/opname/{opname}/setujui', [StockOpnameController::class, 'approve'])->whereNumber('opname')->name('opname.setujui');
    });
});
