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
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\KasController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PersediaanController;
use App\Http\Controllers\PiutangController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\SimpananController;
use App\Http\Controllers\SimpanPinjamController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\TagihanSayaController;
use App\Models\Bagian;
use App\Models\Piutang;
use App\Models\User;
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

    // ---- Anggota: read-only view of their own tagihan ----
    Route::middleware(['role:anggota'])->group(function () {
        Route::get('/tagihan-saya', [TagihanSayaController::class, 'index'])->name('tagihan-saya');
        Route::get('/tagihan-saya/{period}', [TagihanSayaController::class, 'show'])
            ->where('period', '\d{4}-\d{2}')
            ->name('tagihan-saya.show');
    });

    // ---- Operational pages shared by Admin and Kasir ----
    Route::middleware(['role:admin,kasir'])->group(function () {
        Route::get('/kasir', function () {
            $periode = Piutang::periodFor(now());
            // Minimal member picker data for POS/tagihan; full member records stay Admin-only.
            $anggotaPilihan = User::with('bagian')
                ->aktif()
                ->select('user_id', 'name', 'nomor_anggota', 'bagian_id')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'user_id' => $u->user_id,
                    'nama' => $u->name,
                    'nomor_anggota' => $u->nomor_anggota,
                    'bagian_id' => $u->bagian_id,
                    'bagian' => $u->bagian?->nama,
                ]);

            $bagianPotongGaji = Bagian::where('is_active', true)->orderBy('nama')->get();

            return view('contents.kasir', compact('anggotaPilihan', 'bagianPotongGaji', 'periode'));
        })->name('kasir.index');

        Route::get('/search-products', [KasirController::class, 'search'])->name('kasir.search');
        Route::post('/kasir/proses-pembayaran', [KasirController::class, 'prosesPembayaran'])->name('kasir.prosespembayaran');

        // Reports: Kasir only sees their own totals; Admin sees the whole store.
        Route::prefix('admin')->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
            Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
            Route::get('/laporan/tagihan-perorangan-cetak', [LaporanController::class, 'cetakTagihanPerorangan'])->name('laporan.tagihan-perorangan.cetak');
            Route::get('/laporan/{report}/export', [LaporanController::class, 'export'])->whereIn('report', array_keys(LaporanController::REPORTS))->name('laporan.export');
            Route::get('/laporan/{report}', [LaporanController::class, 'show'])->whereIn('report', array_keys(LaporanController::REPORTS))->name('laporan.show');
            Route::get('/laporan-bulanan', [DashboardController::class, 'monthlyReport'])->name('admin.monthlyreport');
            Route::get('/laporan-harian/export', [DashboardController::class, 'exportHarian'])->name('admin.dashboard.export');
            Route::get('/laporan-bulanan/export', [DashboardController::class, 'exportBulanan'])->name('admin.monthlyreport.export');
            Route::get('/produk-terlaris', [DashboardController::class, 'getProdukTerlaris'])->name('dashboard.produkTerlaris');
            Route::put('/piutang/{piutang}/tandai-lunas', [PiutangController::class, 'tandaiLunas'])->name('piutang.tandai-lunas');
        });

        // Products: Kasir may receive/dispose stock with a reason but never
        // change the master data or prices.
        Route::prefix('kelola/produk')->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('products.index');
            Route::get('/search', [ProductController::class, 'search'])->name('products.search');
            Route::post('/{id}/terima-stok', [ProductController::class, 'terimaStok'])->name('products.terimaStok');
            Route::post('/{id}/hapus-stok', [ProductController::class, 'hapusStok'])->name('products.hapusStok');
            Route::post('/print-barcode', [ProductController::class, 'printBarcode'])->name('products.printBarcode');
        });

        Route::prefix('admin')->group(function () {
            Route::get('/retur', [ReturnController::class, 'index'])->name('retur.index');
            Route::post('/retur/anggota', [ReturnController::class, 'storeAnggota'])->name('retur.anggota');
            Route::post('/retur/supplier', [ReturnController::class, 'storeSupplier'])->name('retur.supplier');

            Route::get('/opname', [StockOpnameController::class, 'index'])->name('opname.index');
            Route::post('/opname', [StockOpnameController::class, 'store'])->name('opname.store');
            Route::get('/opname/{opname}', [StockOpnameController::class, 'show'])->whereNumber('opname')->name('opname.show');
            Route::post('/opname/{opname}/hitung', [StockOpnameController::class, 'save'])->whereNumber('opname')->name('opname.hitung');

            Route::get('/tagihan', [TagihanController::class, 'index'])->name('tagihan.index');
            Route::get('/tagihan/export', [TagihanController::class, 'export'])->name('tagihan.export');
            Route::get('/tagihan/detail', [TagihanController::class, 'detail'])->name('tagihan.detail');
            Route::get('/tagihan/cetak', [TagihanController::class, 'cetak'])->name('tagihan.cetak');
            Route::post('/tagihan/pelunasan', [TagihanController::class, 'pelunasan'])->name('tagihan.pelunasan');
        });
    });

    // ---- Admin-only management ----
    Route::middleware(['role:admin'])->prefix('admin')->group(function () {
        Route::prefix('kelola/produk')->group(function () {
            Route::post('/', [ProductController::class, 'store'])->name('products.store');
            Route::put('/{id}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('/{id}/nonaktifkan', [ProductController::class, 'nonaktifkan'])->name('products.nonaktifkan');
            Route::post('/category', [ProductController::class, 'storeCategory'])->name('products.category.store');
            Route::delete('/category/{category_id}', [ProductController::class, 'destroyCategory'])->name('products.category.destroy');
        });

        Route::get('/karyawan', [KaryawanController::class, 'index'])->name('karyawan.index');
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

        Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
        Route::put('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');
        Route::post('/pengaturan/mata-anggaran', [PengaturanController::class, 'storeAnggaran'])->name('pengaturan.mata-anggaran.store');
        Route::put('/pengaturan/mata-anggaran/{mataAnggaran}', [PengaturanController::class, 'updateAnggaran'])->name('pengaturan.mata-anggaran.update');

        Route::get('/kas', [KasController::class, 'index'])->name('kas.index');
        Route::post('/kas/pengeluaran', [KasController::class, 'storePengeluaran'])->name('kas.pengeluaran');
        Route::post('/kas/penerimaan', [KasController::class, 'storePenerimaan'])->name('kas.penerimaan');
        Route::post('/kas/saldo', [KasController::class, 'storeSaldo'])->name('kas.saldo');
        Route::post('/kas/impor-historis', [KasController::class, 'importHistorik'])->name('kas.impor-historis');
        Route::post('/kas/impor-pinjaman', [KasController::class, 'importSaldoPinjaman'])->name('kas.impor-pinjaman');
        Route::get('/kas/impor-pinjaman/preview', [KasController::class, 'previewSaldoPinjaman'])->name('kas.impor-pinjaman.preview');
        Route::post('/kas/impor-pinjaman/confirm', [KasController::class, 'confirmSaldoPinjaman'])->name('kas.impor-pinjaman.confirm');
        Route::post('/kas/{kas}/balik', [KasController::class, 'reverse'])->whereNumber('kas')->name('kas.balik');
        Route::post('/kas/fisik', [KasController::class, 'storeFisik'])->name('kas.fisik');

        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/template/{type}', [ImportController::class, 'template'])->name('import.template');
        Route::post('/import/anggota', [ImportController::class, 'employees'])->name('import.anggota');
        Route::post('/import/produk', [ImportController::class, 'products'])->name('import.produk');
        Route::get('/import/errors/{batch}', [ImportController::class, 'errors'])->whereNumber('batch')->name('import.errors');
        Route::get('/import/passwords', [ImportController::class, 'passwords'])->name('import.passwords');

        Route::get('/persediaan', [PersediaanController::class, 'harian'])->name('persediaan.harian');
        Route::get('/persediaan/harian/export', [PersediaanController::class, 'harianExport'])->name('persediaan.harian.export');
        Route::get('/persediaan/rekap', [PersediaanController::class, 'rekap'])->name('persediaan.rekap');
        Route::get('/persediaan/cetak', [PersediaanController::class, 'cetak'])->name('persediaan.cetak');
        Route::get('/persediaan/export', [PersediaanController::class, 'export'])->name('persediaan.export');

        Route::post('/tagihan/penyesuaian', [TagihanController::class, 'penyesuaian'])->name('tagihan.penyesuaian');
        Route::post('/retur/{return}/batalkan', [ReturnController::class, 'cancel'])->whereNumber('return')->name('retur.batalkan');
        Route::post('/opname/{opname}/setujui', [StockOpnameController::class, 'approve'])->whereNumber('opname')->name('opname.setujui');
        Route::get('/opname/{opname}/export', [StockOpnameController::class, 'export'])->whereNumber('opname')->name('opname.export');
        Route::get('/opname/{opname}/cetak', [StockOpnameController::class, 'cetak'])->whereNumber('opname')->name('opname.cetak');

        // Unit Simpan Pinjam (P2 / issue #1)
        Route::get('/simpan-pinjam', [SimpanPinjamController::class, 'index'])->name('simpan-pinjam.index');
        Route::post('/simpan-pinjam', [SimpanPinjamController::class, 'store'])->name('simpan-pinjam.store');
        Route::get('/simpan-pinjam/laporan', [SimpanPinjamController::class, 'laporan'])->name('simpan-pinjam.laporan');
        Route::get('/simpan-pinjam/{pinjaman}', [SimpanPinjamController::class, 'show'])->whereNumber('pinjaman')->name('simpan-pinjam.show');
        Route::post('/simpan-pinjam/{pinjaman}/pelunasan', [SimpanPinjamController::class, 'lunasi'])->whereNumber('pinjaman')->name('simpan-pinjam.lunasi');
        Route::get('/simpan-pinjam/{pinjaman}/invoice', [SimpanPinjamController::class, 'invoice'])->whereNumber('pinjaman')->name('simpan-pinjam.invoice');
        Route::post('/simpan-pinjam/angsuran/{angsuran}/bayar', [SimpanPinjamController::class, 'bayarAngsuran'])->name('simpan-pinjam.bayar-angsuran');
        Route::post('/simpan-pinjam/angsuran/{angsuran}/terima', [SimpanPinjamController::class, 'terimaAngsuran'])->name('simpan-pinjam.terima-angsuran');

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
        Route::post('/simpanan/pokok', [SimpananController::class, 'storePokok'])->name('simpanan.pokok');
        Route::post('/simpanan/pokok/tarik', [SimpananController::class, 'tarikPokok'])->name('simpanan.tarik-pokok');
    });
});
