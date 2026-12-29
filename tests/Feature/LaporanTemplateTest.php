<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\Category;
use App\Models\KasTransaksi;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\User;
use App\Services\PinjamanService;
use App\Services\SimpananService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'nomor_anggota' => 'ADM-LAP', 'name' => 'Admin Laporan', 'role' => 'admin',
            'password' => bcrypt('password'), 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private function kasir(): User
    {
        return User::create([
            'nomor_anggota' => 'KSR-LAP', 'name' => 'Kasir Laporan', 'role' => 'kasir',
            'password' => bcrypt('password'), 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    public function test_admin_can_open_and_export_every_template_report(): void
    {
        $admin = $this->admin();
        $bagian = Bagian::create(['nama' => 'Keuangan', 'is_active' => true]);
        $anggota = User::create(['nomor_anggota' => 'ANG-LAP', 'name' => 'Anggota Laporan', 'role' => 'anggota', 'bagian_id' => $bagian->id]);
        $reports = array_keys(\App\Http\Controllers\LaporanController::REPORTS);

        foreach ($reports as $report) {
            $params = ['report' => $report, 'bulan' => '2026-09', 'tahun' => 2026, 'bagian_id' => $bagian->id, 'user_id' => $anggota->user_id];
            $this->actingAs($admin)->get(route('laporan.show', $params))->assertOk();

            $response = $this->actingAs($admin)->get(route('laporan.export', $params));
            $response->assertOk();
            $this->assertStringStartsWith('PK', $response->streamedContent());
        }
    }

    public function test_kasir_cannot_open_financial_reports_but_can_open_tagihan_reports(): void
    {
        $kasir = $this->kasir();
        $bagian = Bagian::create(['nama' => 'Keuangan', 'is_active' => true]);
        $anggota = User::create(['nomor_anggota' => 'ANG-2', 'name' => 'Anggota Dua', 'role' => 'anggota', 'bagian_id' => $bagian->id]);

        $this->actingAs($kasir)->get(route('laporan.show', ['report' => 'kas-sp']))->assertForbidden();
        $this->actingAs($kasir)->get(route('laporan.show', ['report' => 'tagihan-kantor', 'bagian_id' => $bagian->id]))->assertOk();
        $this->actingAs($kasir)->get(route('laporan.show', ['report' => 'tagihan-karyawan', 'user_id' => $anggota->user_id]))->assertOk();
    }

    public function test_loan_disbursement_and_installment_create_simpan_pinjaman_cash_entries(): void
    {
        $admin = $this->admin();
        $anggota = User::create(['nomor_anggota' => 'ANG-3', 'name' => 'Peminjam', 'role' => 'anggota']);

        $pinjaman = app(PinjamanService::class)->ajukan($anggota, 10_000_000, 10, 'potong_gaji', now()->startOfMonth(), false, $admin);

        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'pinjaman', 'arah' => 'keluar', 'source_id' => $pinjaman->id]);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'administrasi_pinjaman', 'arah' => 'masuk']);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'simpanan_sukarela', 'arah' => 'masuk']);

        $angsuran = $pinjaman->angsuran()->first();
        app(PinjamanService::class)->bayarAngsuran($angsuran, $admin);

        $this->assertDatabaseHas('pinjaman_angsuran_pembayaran', ['pinjaman_angsuran_id' => $angsuran->id, 'jumlah' => $angsuran->total()]);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'angsuran_pokok', 'source_id' => $angsuran->id]);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'bunga_pinjaman', 'source_id' => $angsuran->id]);
    }

    public function test_partial_installment_payment_keeps_arrears_and_records_cash(): void
    {
        $admin = $this->admin();
        $anggota = User::create(['nomor_anggota' => 'ANG-4', 'name' => 'Peminjam Sebagian', 'role' => 'anggota']);
        $pinjaman = app(PinjamanService::class)->ajukan($anggota, 1_000_000, 10, 'bayar_sendiri', now()->startOfMonth(), false, $admin);
        $angsuran = $pinjaman->angsuran()->first();

        app(PinjamanService::class)->catatPembayaran($angsuran, 50000, 'transfer', now(), null, $admin);

        $this->assertSame('belum_lunas', $angsuran->fresh()->status);
        $this->assertEquals(50000, $angsuran->fresh()->totalDibayar());
        $this->assertGreaterThan(0, KasTransaksi::where('kategori', 'angsuran_pokok')->sum('amount'));
    }

    public function test_office_report_classifies_consumption_and_budget_code(): void
    {
        $admin = $this->admin();
        $bagian = Bagian::create(['nama' => 'Keuangan', 'is_active' => true]);
        $peminta = User::create(['nomor_anggota' => 'ANG-5', 'name' => 'Peminta', 'role' => 'anggota', 'bagian_id' => $bagian->id]);
        $category = Category::create(['category_name' => 'Konsumsi', 'jenis_piutang' => 'pertokoan']);
        $product = Product::create(['product_name' => 'Aqua', 'category_id' => $category->category_id, 'quantity_in_stock' => 0, 'harga_beli' => 3000, 'harga_jual' => 5000, 'jenis_permintaan' => 'konsumsi']);
        $order = \App\Models\Order::create(['order_date' => now(), 'peminta_user_id' => $peminta->user_id, 'peruntukan' => 'rapat']);
        \App\Models\OrderDetail::create(['order_id' => $order->order_id, 'product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 5000, 'unit_cost' => 3000]);
        $payment = \App\Models\Payment::create(['order_id' => $order->order_id, 'payment_date' => now(), 'payment_amount' => 10000, 'payment_method' => 'potong_gaji']);
        Piutang::create(['bagian_id' => $bagian->id, 'source_type' => 'pembelian', 'source_id' => $payment->payment_id, 'amount' => 10000, 'status' => 'belum_lunas', 'period' => now()->format('Y-m')]);

        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'tagihan-kantor', 'bulan' => now()->format('Y-m'), 'bagian_id' => $bagian->id]))
            ->assertOk()->assertSee('Aqua')->assertSee('96.02.51');
    }

    public function test_stock_and_profit_reports_use_period_movements_and_sales(): void
    {
        $admin = $this->admin();
        $category = Category::create(['category_name' => 'Sembako']);
        $product = Product::create(['product_name' => 'Beras', 'category_id' => $category->category_id, 'quantity_in_stock' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);
        $order = \App\Models\Order::create(['order_date' => now()]);
        $detail = \App\Models\OrderDetail::create(['order_id' => $order->order_id, 'product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 1500, 'unit_cost' => 1000]);
        \App\Models\OrderDetailBatch::create(['order_detail_id' => $detail->order_detail_id, 'batch_id' => $product->batches()->first()->id, 'qty' => 2, 'unit_cost' => 1000]);
        \App\Models\Payment::create(['order_id' => $order->order_id, 'payment_date' => now(), 'payment_amount' => 3000, 'payment_method' => 'cash']);
        \App\Models\StockMovement::create(['product_id' => $product->product_id, 'batch_id' => $product->batches()->first()->id, 'type' => 'keluar', 'qty' => -2, 'unit_cost' => 1000, 'occurred_at' => now(), 'reference_type' => 'order_details', 'reference_id' => $detail->order_detail_id]);

        $bulan = now()->format('Y-m');
        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'stock-kategori', 'bulan' => $bulan]))->assertOk()->assertSee('Beras');
        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'laba-pertokoan', 'bulan' => $bulan]))->assertOk()->assertSee('Sembako');
    }

    public function test_pembelian_batch_report_lists_each_batch_unit_cost_and_restricts_kasir(): void
    {
        $admin = $this->admin();
        $kasir = $this->kasir();
        $category = Category::create(['category_name' => 'Minuman']);
        $product = Product::create(['product_name' => 'Kopi Sachet', 'category_id' => $category->category_id, 'quantity_in_stock' => 0, 'harga_beli' => 1000, 'harga_jual' => 2000]);

        $receiptA = \App\Models\StockReceipt::create(['received_at' => now(), 'supplier_name' => 'Supplier A', 'note' => 'Kulak awal']);
        $receiptB = \App\Models\StockReceipt::create(['received_at' => now(), 'supplier_name' => 'Supplier B', 'note' => 'Harga baru']);

        \App\Models\ProductBatch::create([
            'product_id' => $product->product_id,
            'stock_receipt_id' => $receiptA->id,
            'qty_received' => 10,
            'qty_remaining' => 6,
            'unit_cost' => 1100,
            'received_at' => now(),
        ]);
        \App\Models\ProductBatch::create([
            'product_id' => $product->product_id,
            'stock_receipt_id' => $receiptB->id,
            'qty_received' => 5,
            'qty_remaining' => 5,
            'unit_cost' => 1350,
            'received_at' => now(),
        ]);

        $bulan = now()->format('Y-m');
        $this->actingAs($kasir)->get(route('laporan.show', ['report' => 'pembelian-batch', 'bulan' => $bulan]))->assertForbidden();

        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'pembelian-batch', 'bulan' => $bulan]))
            ->assertOk()
            ->assertSee('Detail Pembelian per Batch')
            ->assertSee('Kopi Sachet')
            ->assertSee('Supplier A')
            ->assertSee('Supplier B')
            ->assertSee('1.100')
            ->assertSee('1.350')
            ->assertSee('17.750');
    }

    public function test_employee_billing_report_lists_daily_purchases_in_cutoff_window(): void
    {
        // Window for bulan X is 16 X-1 .. 15 X; pin to mid-window so the test is date-independent.
        $this->travelTo(now()->startOfMonth()->addDays(9));
        $admin = $this->admin();
        $employee = User::create(['nomor_anggota' => 'ANG-6', 'name' => 'Pembeli Harian', 'role' => 'anggota']);
        $category = Category::create(['category_name' => 'Snack', 'jenis_piutang' => 'pertokoan']);
        $product = Product::create(['product_name' => 'Keripik', 'category_id' => $category->category_id, 'quantity_in_stock' => 5, 'harga_beli' => 1000, 'harga_jual' => 2000]);
        $order = \App\Models\Order::create(['order_date' => now(), 'pembeli_user_id' => $employee->user_id]);
        \App\Models\OrderDetail::create(['order_id' => $order->order_id, 'product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 2000, 'unit_cost' => 1000]);
        $payment = \App\Models\Payment::create(['order_id' => $order->order_id, 'payment_date' => now(), 'payment_amount' => 2000, 'payment_method' => 'potong_gaji']);
        Piutang::create(['user_id' => $employee->user_id, 'source_type' => 'pembelian', 'source_id' => $payment->payment_id, 'amount' => 2000, 'status' => 'belum_lunas', 'period' => Piutang::periodFor(now())]);

        $bulan = now()->format('Y-m');
        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'tagihan-karyawan-global', 'bulan' => $bulan]))->assertOk()->assertSee('Pembeli Harian')->assertSee('Keripik');
        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'tagihan-karyawan', 'bulan' => $bulan, 'user_id' => $employee->user_id]))->assertOk()->assertSee('Keripik');
    }

    public function test_global_billing_report_nets_adjustments_and_lists_adjustment_only_members(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(9));
        $admin = $this->admin();
        $category = Category::create(['category_name' => 'Snack', 'jenis_piutang' => 'pertokoan']);
        $product = Product::create(['product_name' => 'Keripik', 'category_id' => $category->category_id, 'quantity_in_stock' => 5, 'harga_beli' => 1000, 'harga_jual' => 2000]);

        $dibeli = User::create(['nomor_anggota' => 'ANG-8', 'name' => 'Pembeli Retur', 'role' => 'anggota']);
        $order = \App\Models\Order::create(['order_date' => now(), 'pembeli_user_id' => $dibeli->user_id]);
        \App\Models\OrderDetail::create(['order_id' => $order->order_id, 'product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 2000, 'unit_cost' => 1000]);
        $payment = \App\Models\Payment::create(['order_id' => $order->order_id, 'payment_date' => now(), 'payment_amount' => 2000, 'payment_method' => 'potong_gaji']);
        Piutang::create(['user_id' => $dibeli->user_id, 'source_type' => 'pembelian', 'source_id' => $payment->payment_id, 'amount' => 2000, 'status' => 'belum_lunas', 'period' => Piutang::periodFor(now())]);
        Piutang::create(['user_id' => $dibeli->user_id, 'source_type' => 'penyesuaian', 'source_id' => 0, 'amount' => -2000, 'keterangan' => 'Retur: salah beli', 'status' => 'belum_lunas', 'period' => Piutang::periodFor(now())]);

        $hanyaKoreksi = User::create(['nomor_anggota' => 'ANG-9', 'name' => 'Hanya Koreksi', 'role' => 'anggota']);
        Piutang::create(['user_id' => $hanyaKoreksi->user_id, 'source_type' => 'penyesuaian', 'source_id' => 0, 'amount' => -500, 'keterangan' => 'Koreksi', 'status' => 'belum_lunas', 'period' => Piutang::periodFor(now())]);

        $data = app(\App\Services\LaporanTemplateService::class)->rekapTagihanKaryawan(now()->format('Y-m'));
        $totals = $data['rows']->mapWithKeys(fn ($r) => [$r['user']->name => $r['total']]);

        $this->assertEquals(0, $totals['Pembeli Retur']);
        $this->assertEquals(-500, $totals['Hanya Koreksi']);
        $this->assertEquals(-500, $data['total']);

        $this->actingAs($admin)->get(route('laporan.show', ['report' => 'tagihan-karyawan-global', 'bulan' => now()->format('Y-m')]))
            ->assertOk()->assertSee('Hanya Koreksi');
    }

    public function test_admin_can_save_report_settings_and_mata_anggaran(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('pengaturan.index'))->assertOk();
        $this->actingAs($admin)->put(route('pengaturan.update'), [
            'nama_instansi' => 'PDAM Gresik', 'nama_koperasi' => 'Kopkar Tirta Suci', 'kota' => 'Gresik', 'ketua' => 'Ketua Baru',
        ])->assertRedirect();
        $this->assertDatabaseHas('pengaturan', ['kunci' => 'ketua', 'nilai' => 'Ketua Baru']);
        $this->actingAs($admin)->post(route('pengaturan.mata-anggaran.store'), ['kode' => '96.99.99', 'nama' => 'Baru', 'kelompok' => 'Lain-lain'])->assertRedirect();
        $this->assertDatabaseHas('mata_anggaran', ['kode' => '96.99.99']);
    }

    public function test_savings_withdrawal_reduces_balance_and_records_cash(): void
    {
        $admin = $this->admin();
        $anggota = User::create(['nomor_anggota' => 'ANG-7', 'name' => 'Penabung', 'role' => 'anggota']);
        app(SimpananService::class)->setorSukarela($anggota, 100000, now(), null, $admin);

        $this->actingAs($admin)->post(route('kas.pengeluaran'), [
            'kategori' => 'pengembalian_simpanan', 'amount' => 40000, 'occurred_at' => now()->toDateString(),
            'user_id' => $anggota->user_id, 'jenis_simpanan' => 'sukarela',
        ])->assertRedirect();

        $this->assertEquals(60000, app(SimpananService::class)->saldo($anggota)['sukarela']);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'pengembalian_simpanan', 'arah' => 'keluar']);
    }

    public function test_historical_cash_import_adds_simpan_pinjam_entries(): void
    {
        $admin = $this->admin();
        $csv = "bulan,kategori,arah,jumlah\n2026-01,simpanan_wajib,masuk,150000\n2026-01,gaji,keluar,500000\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('kas.csv', $csv);

        $this->actingAs($admin)->post(route('kas.impor-historis'), ['file' => $file])->assertRedirect();

        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'simpanan_wajib', 'amount' => 150000, 'arah' => 'masuk']);
        $this->assertDatabaseHas('kas_transaksi', ['unit' => 'simpan_pinjam', 'kategori' => 'gaji', 'amount' => 500000, 'arah' => 'keluar']);
    }


    public function test_opening_loan_import_creates_schedule_without_cash(): void
    {
        $admin = $this->admin();
        $anggota = User::create(['nomor_anggota' => 'ANG-8', 'name' => 'Pinjaman Lama', 'role' => 'anggota']);
        $csv = "nomor_anggota,pokok,tenor,bunga_persen,angsuran_ke,tanggal_mulai,metode_bayar\nANG-8,1200000,12,1,3,2026-01-15,bayar_sendiri\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('pinjaman.csv', $csv);

        $this->actingAs($admin)->post(route('kas.impor-pinjaman'), ['file' => $file])->assertRedirect();

        $pinjaman = \App\Models\Pinjaman::where('user_id', $anggota->user_id)->first();
        $this->assertNotNull($pinjaman);
        $this->assertSame(12, $pinjaman->angsuran()->count());
        $this->assertSame('lunas', $pinjaman->angsuran()->where('bulan_ke', 1)->first()->status);
        $this->assertSame('belum_lunas', $pinjaman->angsuran()->where('bulan_ke', 3)->first()->status);
        $this->assertDatabaseCount('kas_transaksi', 0);
    }


    public function test_cashier_persists_consumption_purpose_on_office_sale(): void
    {
        $kasir = $this->kasir();
        $bagian = Bagian::create(['nama' => 'Keuangan', 'is_active' => true]);
        $peminta = User::create(['nomor_anggota' => 'ANG-9', 'name' => 'Peminta Rapat', 'role' => 'anggota', 'bagian_id' => $bagian->id]);
        $category = Category::create(['category_name' => 'Konsumsi', 'jenis_piutang' => 'pertokoan']);
        $product = Product::create(['product_name' => 'Kue Rapat', 'category_id' => $category->category_id, 'quantity_in_stock' => 5, 'harga_beli' => 1000, 'harga_jual' => 2000, 'jenis_permintaan' => 'konsumsi']);

        $this->actingAs($kasir)->post(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'bagian',
            'bagian_id' => $bagian->id,
            'peminta_user_id' => $peminta->user_id,
            'peruntukan' => 'rapat',
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['peminta_user_id' => $peminta->user_id, 'peruntukan' => 'rapat']);
    }


    public function test_opening_loan_import_has_preview_and_mass_print(): void
    {
        $admin = $this->admin();
        $employee = User::create(['nomor_anggota' => 'ANG-10', 'name' => 'Anggota Pratinjau', 'role' => 'anggota']);
        $csv = "nama,pokok,tenor,angsuran_ke\nAnggota Pratinjau,1200000,12,1\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('pinjaman.csv', $csv);

        $this->actingAs($admin)->post(route('kas.impor-pinjaman'), ['file' => $file, 'preview' => 1])
            ->assertRedirect(route('kas.impor-pinjaman.preview'));
        $this->actingAs($admin)->get(route('kas.impor-pinjaman.preview'))->assertOk()->assertSee('Anggota Pratinjau');

        $this->actingAs($admin)->get(route('laporan.tagihan-perorangan.cetak', ['bulan' => now()->format('Y-m')]))
            ->assertOk();
    }

}
