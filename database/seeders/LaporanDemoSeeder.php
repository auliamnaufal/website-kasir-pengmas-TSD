<?php

namespace Database\Seeders;

use App\Models\Bagian;
use App\Models\Category;
use App\Models\KasFisik;
use App\Models\KasSaldoAwal;
use App\Models\MataAnggaran;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailBatch;
use App\Models\Payment;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\Pengaturan;
use App\Models\SimpananPokok;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\User;
use App\Services\KasService;
use App\Services\SimpananService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Data demo tambahan agar semua 16 laporan punya isi yang bisa dilihat.
 * Jalankan setelah DatabaseSeeder + DemoSeeder:
 *   php artisan db:seed --class=LaporanDemoSeeder
 */
class LaporanDemoSeeder extends Seeder
{
    public function run(KasService $kas, SimpananService $simpanan): void
    {
        $admin = User::firstOrCreate(
            ['nomor_anggota' => 'EMP00001'],
            ['name' => 'Admin User', 'email' => 'emp00001@example.com', 'role' => 'admin', 'jabatan' => 'Direksi', 'password' => Hash::make('password'), 'must_change_password' => false, 'is_active' => true]
        );
        User::firstOrCreate(
            ['nomor_anggota' => 'EMP00002'],
            ['name' => 'Karyawan User', 'email' => 'emp00002@example.com', 'role' => 'kasir', 'jabatan' => 'Staff', 'password' => Hash::make('password'), 'must_change_password' => false, 'is_active' => true]
        );

        // Struktur organisasi
        $cabang = Bagian::firstOrCreate(['nama' => 'Cabang Gresik'], ['is_active' => true]);
        $keuangan = Bagian::firstOrCreate(['nama' => 'Unit Keuangan'], ['induk_id' => $cabang->id, 'kepala_user_id' => $admin->user_id, 'is_active' => true]);
        $layanan = Bagian::firstOrCreate(['nama' => 'Unit Pelayanan'], ['induk_id' => $cabang->id, 'kepala_user_id' => $admin->user_id, 'is_active' => true]);

        $anggota = User::where('role', 'anggota')->orderBy('user_id')->get();
        foreach ($anggota as $i => $user) {
            $user->update([
                'bagian_id' => $i % 2 === 0 ? $keuangan->id : $layanan->id,
                'kelompok_penagihan' => match ($i % 3) {
                    0 => 'pegawai_pdam',
                    1 => 'capeg_pdam',
                    default => 'karyawan_koperasi',
                },
            ]);
        }

        // Pengaturan laporan
        foreach ([
            'nama_instansi' => 'KANTOR PDAM KABUPATEN GRESIK',
            'nama_koperasi' => 'KOPKAR "TIRTA SUCI"',
            'kota' => 'Gresik',
            'ketua' => 'Andi Pratama',
            'bendahara_sp' => 'Bunga Lestari',
            'bendahara_pertokoan' => 'Candra Wijaya',
            'administrator_pertokoan' => 'Dewi Anggraini',
        ] as $kunci => $nilai) {
            Pengaturan::simpan($kunci, $nilai);
        }

        // Kategori dan produk contoh
        $catKonsumsi = Category::firstOrCreate(['category_name' => 'Konsumsi'], ['jenis_piutang' => 'pertokoan']);
        $catAtk = Category::firstOrCreate(['category_name' => 'ATK'], ['jenis_piutang' => 'pertokoan']);
        $catFotocopy = Category::firstOrCreate(['category_name' => 'Fotocopy'], ['jenis_piutang' => 'pertokoan']);
        $catKonsinyasi = Category::firstOrCreate(['category_name' => 'Konsinyasi'], ['jenis_piutang' => 'konsinyasi']);
        Category::firstOrCreate(['category_name' => 'Perkopian'], ['jenis_piutang' => 'perkopian']);

        $mataKonsumsi = MataAnggaran::where('kode', '96.01.99')->first();
        $mataAtk = MataAnggaran::where('kode', '96.02.11')->first();
        $mataFoto = MataAnggaran::where('kode', '96.02.12')->first();

        $fotocopy = Product::firstOrCreate(['product_name' => 'Fotocopy A4'], [
            'category_id' => $catFotocopy->category_id, 'quantity_in_stock' => 0, 'harga_beli' => 0, 'harga_jual' => 500,
            'jenis_permintaan' => 'fotocopy', 'is_layanan' => true, 'mata_anggaran_id' => $mataFoto?->id,
        ]);
        $aqua = Product::firstOrCreate(['product_name' => 'Aqua Rapat 600ml'], [
            'category_id' => $catKonsumsi->category_id, 'quantity_in_stock' => 50, 'harga_beli' => 3500, 'harga_jual' => 5000,
            'jenis_permintaan' => 'konsumsi', 'mata_anggaran_id' => $mataKonsumsi?->id,
        ]);
        $atk = Product::firstOrCreate(['product_name' => 'Kertas HVS A4'], [
            'category_id' => $catAtk->category_id, 'quantity_in_stock' => 40, 'harga_beli' => 45000, 'harga_jual' => 55000,
            'jenis_permintaan' => 'atk', 'mata_anggaran_id' => $mataAtk?->id,
        ]);
        $snack = Product::firstOrCreate(['product_name' => 'Roti Kering'], [
            'category_id' => $catKonsinyasi->category_id, 'quantity_in_stock' => 30, 'harga_beli' => 8000, 'harga_jual' => 12000,
        ]);

        // Proyek laporan: produk reguler untuk penjualan toko
        $reguler = Product::where('is_layanan', false)->orderBy('product_id')->take(4)->get();
        $bawa = $reguler->first() ?? $aqua;

        // Simpanan pokok untuk semua anggota
        foreach ($anggota as $user) {
            if (! SimpananPokok::where('user_id', $user->user_id)->exists()) {
                $simpanan->setorPokok($user, 500000, now()->subYear(), $admin, 'Simpanan pokok awal');
            }
        }

        // Kas awal dan pengeluaran operasional
        KasSaldoAwal::updateOrCreate(['tahun' => now()->year, 'unit' => 'simpan_pinjam'], ['jumlah' => 5000000]);
        $kas->catat('keluar', 750000, 'gaji', null, 'Gaji petugas koperasi', now()->startOfMonth()->addDays(2), 'simpan_pinjam', 'gaji');
        $kas->catat('keluar', 250000, 'rapat', null, 'Konsumsi rapat bulanan', now()->startOfMonth()->addDays(5), 'simpan_pinjam', 'rapat');
        $kas->catat('masuk', 300000, 'penerimaan_lain', null, 'Penerimaan lain-lain', now()->startOfMonth()->addDays(7), 'simpan_pinjam', 'penerimaan_lain');
        KasFisik::create(['tanggal' => now()->toDateString(), 'pemegang' => 'Bendahara Simpan Pinjam', 'jumlah' => 4500000, 'created_by' => $admin->user_id]);

        // Penjualan toko: tunai dan QRIS, plus potong gaji karyawan
        foreach ([0, 1, 2] as $i) {
            $date = now()->startOfMonth()->addDays($i * 3 + 1);
            $product = $reguler[$i % max(1, $reguler->count())] ?? $bawa;
            $order = $this->order($date, $admin, $product, 2, max(1, (float) $product->harga_jual), max(0, (float) $product->harga_beli), null, null, null);
            $payment = Payment::create(['order_id' => $order->order_id, 'payment_date' => $date, 'payment_amount' => 2 * (float) $product->harga_jual, 'payment_method' => $i === 0 ? 'cash' : 'qris']);
            if ($i === 0) {
                $kas->catat('masuk', (float) $payment->payment_amount, 'penjualan', $order->order_id, 'Penjualan tunai', $date, 'pertokoan', 'penjualan');
            }
            $this->movement($product, $order->orderDetails()->first(), 2, $date);
        }

        // Penjualan Bagian (Perkantoran): periode bulan ini dan bulan lalu
        foreach ([0, 1] as $bulanLalu) {
            $date = $bulanLalu ? now()->subMonthNoOverflow()->startOfMonth()->addDays(10) : now()->startOfMonth()->addDays(4);
            $period = $date->format('Y-m');
            foreach ([
                ['produk' => $fotocopy, 'qty' => 80, 'peruntukan' => 'konsumsi', 'peminta' => $anggota[0] ?? $admin],
                ['produk' => $aqua, 'qty' => 6, 'peruntukan' => 'rapat', 'peminta' => $anggota[1] ?? $admin],
                ['produk' => $atk, 'qty' => 2, 'peruntukan' => 'tamu', 'peminta' => $anggota[2] ?? $admin],
            ] as $item) {
                $order = $this->order($date, $admin, $item['produk'], $item['qty'], (float) $item['produk']->harga_jual, (float) $item['produk']->harga_beli, null, $item['peminta']?->user_id, $item['peruntukan']);
                $payment = Payment::create(['order_id' => $order->order_id, 'payment_date' => $date, 'payment_amount' => $item['qty'] * (float) $item['produk']->harga_jual, 'payment_method' => 'potong_gaji']);
                Piutang::create([
                    'bagian_id' => $keuangan->id, 'source_type' => 'pembelian', 'source_id' => $payment->payment_id,
                    'amount' => $payment->payment_amount, 'status' => 'belum_lunas', 'period' => $period, 'created_at' => $date, 'updated_at' => $date,
                ]);
            }
        }

        // Pembelian karyawan harian (potong gaji) dalam jendela cut-off berjalan
        foreach ($anggota->take(3) as $i => $user) {
            $date = now()->subDays(2 + $i);
            $product = $reguler[$i % max(1, $reguler->count())] ?? $bawa;
            $order = $this->order($date, $admin, $product, 1 + $i, (float) $product->harga_jual, (float) $product->harga_beli, $user->user_id, null, null);
            $payment = Payment::create(['order_id' => $order->order_id, 'payment_date' => $date, 'payment_amount' => (1 + $i) * (float) $product->harga_jual, 'payment_method' => 'potong_gaji']);
            Piutang::create([
                'user_id' => $user->user_id, 'source_type' => 'pembelian', 'source_id' => $payment->payment_id,
                'amount' => $payment->payment_amount, 'status' => 'belum_lunas', 'period' => Piutang::periodFor($date), 'created_at' => $date, 'updated_at' => $date,
            ]);
        }

        // Opname akhir bulan (approved) untuk laporan opname
        $opname = StockOpname::firstOrCreate(['period' => now()->format('Y-m')], [
            'status' => 'approved', 'created_by' => $admin->user_id, 'approved_by' => $admin->user_id,
            'approved_at' => now(), 'note' => 'Demo opname akhir bulan',
        ]);
        foreach ([$bawa, $aqua, $atk] as $product) {
            if (! $product) {
                continue;
            }
            $batch = $product->batches()->first();
            StockOpnameLine::firstOrCreate(
                ['stock_opname_id' => $opname->id, 'product_id' => $product->product_id, 'batch_id' => $batch?->id],
                ['system_qty' => (int) $product->quantity_in_stock, 'counted_qty' => (int) $product->quantity_in_stock, 'difference' => 0]
            );
        }
    }

    private function order($date, User $admin, Product $product, int $qty, float $price, float $cost, ?int $pembeliId, ?int $pemintaId, ?string $peruntukan): Order
    {
        $order = Order::create([
            'order_date' => $date,
            'pembeli_user_id' => $pembeliId,
            'peminta_user_id' => $pemintaId,
            'peruntukan' => $peruntukan,
            'created_by' => $admin->user_id,
        ]);

        OrderDetail::create([
            'order_id' => $order->order_id,
            'product_id' => $product->product_id,
            'quantity' => $qty,
            'unit_price' => $price,
            'unit_cost' => $cost,
        ]);

        return $order;
    }

    private function movement(Product $product, OrderDetail $detail, int $qty, $date): void
    {
        if ($product->is_layanan) {
            return;
        }
        $batch = $product->batches()->first();
        if ($batch) {
            OrderDetailBatch::create([
                'order_detail_id' => $detail->order_detail_id,
                'batch_id' => $batch->id,
                'qty' => $qty,
                'unit_cost' => (float) $batch->unit_cost,
            ]);
        }
        StockMovement::create([
            'product_id' => $product->product_id,
            'batch_id' => $batch?->id,
            'type' => 'keluar',
            'qty' => -$qty,
            'unit_cost' => (float) $product->harga_beli,
            'reference_type' => 'order_details',
            'reference_id' => $detail->order_detail_id,
            'occurred_at' => $date,
            'created_by' => null,
        ]);
    }
}
