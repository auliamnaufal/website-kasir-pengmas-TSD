<?php

namespace App\Services;

use App\Models\Bagian;
use App\Models\KasFisik;
use App\Models\KasSaldoAwal;
use App\Models\KasTransaksi;
use App\Models\MataAnggaran;
use App\Models\OrderDetail;
use App\Models\Pinjaman;
use App\Models\PinjamanAngsuran;
use App\Models\PinjamanAngsuranPembayaran;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Simpanan;
use App\Models\SimpananPokok;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\TagihanPelunasan;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Query untuk 16 laporan template klien. Semua angka dihitung pada akhir
 * periode, bukan dari kondisi hari ini. Laporan memakai bulan kalender untuk
 * Pertokoan/Perkantoran/tagihan karyawan, dan cut-off 16–15 untuk Tagihan
 * Perorangan.
 */
class LaporanTemplateService
{
    public const KAS_MASUK = [
        'simpanan_pokok' => 'Simpanan Pokok',
        'simpanan_wajib' => 'Simpanan Wajib',
        'bunga_pinjaman' => 'Bunga Pinjaman',
        'angsuran_pokok' => 'Angsuran Pokok',
        'administrasi_pinjaman' => 'Administrasi Pinjaman',
        'simpanan_sukarela' => 'Simpanan Sukarela',
        'pelunasan_pokok' => 'Pelunasan Angs. Pokok',
        'bunga_pelunasan' => 'Bunga Pelunasan',
        'penerimaan_lain' => 'Penerimaan Lain-lain',
    ];

    public const KAS_KELUAR = [
        'pinjaman' => 'Pinjaman',
        'dana' => 'Dana',
        'pajak' => 'Pajak',
        'shu' => 'SHU',
        'voucher' => 'Voucher',
        'uang_duka' => 'Uang Duka',
        'pengembalian_simpanan' => 'Pengembalian Simpanan',
        'rat' => 'RAT',
        'seragam_id_card' => 'Seragam + ID Card',
        'thr' => 'THR',
        'gaji' => 'Gaji',
        'honor' => 'Honor',
        'rapat' => 'Rapat',
        'lain_lain' => 'Lain-lain',
        'penghapusan_piutang' => 'Penghapusan Piutang',
        'transfer_pertokoan' => 'Transfer ke Pertokoan',
        'cek_meter' => 'Pengeluaran Cek Meter',
    ];

    public function __construct(private InventoryReportService $inventory) {}

    // ---------------------------------------------------------------- periode

    public function bulan(string $bulan): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $bulan)->startOfMonth();
    }

    public function tahun(int $tahun): array
    {
        return [Carbon::create($tahun, 1, 1)->startOfDay(), Carbon::create($tahun, 12, 31)->endOfDay()];
    }

    /** Jendela cut-off 16 bulan sebelumnya s.d. 15 bulan berjalan. */
    public function jendelaCutoff(Carbon $bulan): array
    {
        return [
            $bulan->copy()->subMonthNoOverflow()->day(16)->startOfDay(),
            $bulan->copy()->day(15)->endOfDay(),
        ];
    }

    // ------------------------------------------------------- Simpan Pinjam

    public function tagihanSimpanPinjam(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $akhir = $awal->copy()->endOfMonth();

        $pinjaman = Pinjaman::with(['user', 'angsuran'])
            ->where('status', 'aktif')
            ->whereHas('angsuran', fn ($q) => $q->whereBetween('jatuh_tempo', [$awal->toDateString(), $akhir->toDateString()])
                ->where('status', '!=', 'pelunasan'))
            ->orderBy('user_id')
            ->get();

        $rows = $pinjaman->map(function (Pinjaman $p) use ($awal, $akhir, $bulan) {
            $due = $p->angsuran
                ->filter(fn ($a) => $a->jatuh_tempo->between($awal, $akhir) && $a->status !== 'pelunasan')
                ->sortBy('bulan_ke');
            $first = $due->first();
            $last = $due->last();

            if (! $first || ! $last) {
                return null;
            }

            $simpananPokok = (float) SimpananPokok::where('user_id', $p->user_id)
                ->whereYear('tanggal', $awal->year)->whereMonth('tanggal', $awal->month)
                ->where('arah', 'masuk')->sum('jumlah');
            $simpananWajib = (float) Simpanan::where('user_id', $p->user_id)
                ->where('jenis', 'wajib')->where('arah', 'masuk')
                ->where('periode', $bulan)->sum('jumlah');

            $toko = Piutang::tagihan()->where('user_id', $p->user_id)
                ->where('period', Piutang::periodFor($akhir))->sum('amount');

            return [
                'pinjaman' => $p,
                'anggota' => $p->user,
                'baru' => $p->tanggal_pengajuan->between($awal, $akhir),
                'pokok' => (float) $p->pokok,
                'sisa_bulan_ini' => (float) $last->sisa_pokok,
                'sisa_bulan_lalu' => (float) $first->sisa_pokok + (float) $first->pokok,
                'simpanan_pokok' => $simpananPokok,
                'simpanan_wajib' => $simpananWajib,
                'bunga' => round((float) $due->sum('bunga'), 2),
                'angsuran' => round((float) $due->sum('pokok'), 2),
                'jumlah' => round((float) $due->sum(fn ($a) => $a->total()), 2),
                'angsuran_ke' => (int) $first->bulan_ke,
                'lama' => (int) $p->tenor,
                'sisa_tenor' => max(0, (int) $p->tenor - (int) $last->bulan_ke),
                'metode' => $p->metode_bayar,
                'kelompok' => $p->user?->kelompok_penagihan ?? 'pegawai_pdam',
                'tagihan_toko' => (float) $toko,
                'total_potongan' => round((float) $due->sum(fn ($a) => $a->total()) + $toko, 2),
            ];
        })->filter()->values();

        $perKelompok = $rows->groupBy('kelompok')->map(fn ($g) => [
            'jumlah' => round((float) $g->sum('jumlah'), 2),
            'anggota' => $g->count(),
        ]);

        $total = round((float) $rows->sum('jumlah'), 2);
        $bayarSendiri = round((float) $rows->where('metode', 'bayar_sendiri')->sum('jumlah'), 2);
        $koperasi = round((float) ($perKelompok['karyawan_koperasi']['jumlah'] ?? 0), 2);
        $capeg = round((float) ($perKelompok['capeg_pdam']['jumlah'] ?? 0), 2);

        $prevAwal = $awal->copy()->subMonthNoOverflow()->startOfMonth();
        $prevAkhir = $prevAwal->copy()->endOfMonth();
        $prevTotal = (float) PinjamanAngsuran::whereBetween('jatuh_tempo', [$prevAwal->toDateString(), $prevAkhir->toDateString()])
            ->where('status', '!=', 'pelunasan')
            ->whereHas('pinjaman', fn ($q) => $q->where('status', 'aktif'))
            ->sum(DB::raw('pokok + bunga'));

        return [
            'bulan' => $awal,
            'rows' => $rows,
            'per_kelompok' => $perKelompok,
            'total' => $total,
            'bayar_sendiri' => $bayarSendiri,
            'potong_koperasi' => $koperasi,
            'potong_capeg' => $capeg,
            'jumlah_terima' => round($total - $bayarSendiri - $koperasi - $capeg, 2),
            'total_toko' => round((float) $rows->sum('tagihan_toko'), 2),
            'total_semua' => round((float) $rows->sum('total_potongan'), 2),
            'previous_total' => round($prevTotal, 2),
            'delta_total' => round($total - $prevTotal, 2),
        ];
    }

    public function rekapPinjamanTahunan(int $tahun): array
    {
        [$awal, $akhir] = $this->tahun($tahun);
        $rows = Pinjaman::with('user')
            ->whereIn('status', ['aktif', 'lunas'])
            ->whereBetween('tanggal_pengajuan', [$awal->toDateString(), $akhir->toDateString()])
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $g) => [
                'anggota' => $g->first()->user,
                'jumlah' => (float) $g->sum('pokok'),
                'kelompok' => $g->first()->user?->kelompok_penagihan ?? 'pegawai_pdam',
            ])
            ->sortBy(fn ($r) => $r['anggota']?->nomor_anggota)
            ->values();

        return [
            'tahun' => $tahun,
            'rows' => $rows,
            'total' => round((float) $rows->sum('jumlah'), 2),
            'koperasi' => round((float) $rows->where('kelompok', 'karyawan_koperasi')->sum('jumlah'), 2),
        ];
    }

    public function rekapDaftarPinjaman(int $tahun): array
    {
        $rows = [];
        for ($m = 1; $m <= 12; $m++) {
            $awal = Carbon::create($tahun, $m, 1);
            $akhir = $awal->copy()->endOfMonth();
            $q = Pinjaman::whereIn('status', ['aktif', 'lunas'])
                ->whereBetween('tanggal_pengajuan', [$awal->toDateString(), $akhir->toDateString()]);
            $jumlah = (float) (clone $q)->sum('pokok');
            $rows[] = [
                'bulan' => $awal,
                'peminjam' => (int) (clone $q)->distinct('user_id')->count('user_id'),
                'pinjaman' => $jumlah,
                'administrasi' => round($jumlah * (float) config('simpan_pinjam.administrasi_pendapatan_persen') / 100, 2),
                'sukarela' => round($jumlah * (float) config('simpan_pinjam.administrasi_sukarela_persen') / 100, 2),
            ];
        }

        $total = round(array_sum(array_column($rows, 'pinjaman')), 2);
        $tahunan = $this->rekapPinjamanTahunan($tahun)['total'];

        return [
            'tahun' => $tahun,
            'rows' => $rows,
            'total' => $total,
            'selisih' => round($total - $tahunan, 2),
        ];
    }

    public function rincianPinjaman(int $tahun): array
    {
        $rows = Pinjaman::with('user')
            ->whereIn('status', ['aktif', 'lunas'])
            ->whereYear('tanggal_pengajuan', $tahun)
            ->orderBy('tanggal_pengajuan')
            ->get();

        return collect(range(1, 12))->map(fn ($m) => [
            'bulan' => Carbon::create($tahun, $m, 1),
            'rows' => $rows->filter(fn ($p) => $p->tanggal_pengajuan->month === $m)->values(),
            'total' => round((float) $rows->filter(fn ($p) => $p->tanggal_pengajuan->month === $m)->sum('pokok'), 2),
        ])->all();
    }

    public function rincianPelunasan(int $tahun): array
    {
        $rows = Pinjaman::with(['user', 'angsuran'])
            ->where('status', 'lunas')
            ->whereYear('dilunasi_pada', $tahun)
            ->orderBy('dilunasi_pada')
            ->get()
            ->map(function (Pinjaman $p) {
                $lunas = $p->angsuran->where('status', 'lunas');
                $pelunasan = $p->angsuran->where('status', 'pelunasan');

                if ($pelunasan->isEmpty()) {
                    return null;
                }

                $pokok = round((float) $pelunasan->sum('pokok'), 2);
                $bunga = round((float) $p->pelunasan_bunga - (float) $lunas->sum('bunga'), 2);

                return [
                    'pinjaman' => $p,
                    'anggota' => $p->user,
                    'pokok' => $pokok,
                    'bunga' => max(0, $bunga),
                    'total' => round($pokok + max(0, $bunga), 2),
                ];
            })->filter()->values();

        return collect(range(1, 12))->map(fn ($m) => [
            'bulan' => Carbon::create($tahun, $m, 1),
            'rows' => $rows->filter(fn ($r) => $r['pinjaman']->dilunasi_pada?->month === $m)->values(),
            'total' => round((float) $rows->filter(fn ($r) => $r['pinjaman']->dilunasi_pada?->month === $m)->sum('total'), 2),
        ])->all();
    }

    public function rekonsiliasiPenagihan(string $bulan): array
    {
        [$awal, $akhir] = $this->jendelaCutoff($this->bulan($bulan));

        $pembayaran = PinjamanAngsuranPembayaran::with(['angsuran.pinjaman.user'])
            ->whereBetween('dibayar_pada', [$awal, $akhir])
            ->get();

        $tagihan = PinjamanAngsuran::with('pinjaman.user')
            ->whereBetween('jatuh_tempo', [$awal->toDateString(), $akhir->toDateString()])
            ->where('status', '!=', 'pelunasan')
            ->get();

        $perAnggota = $tagihan->groupBy(fn ($a) => $a->pinjaman?->user_id)->map(function ($g, $uid) use ($pembayaran) {
            $anggota = $g->first()->pinjaman?->user;
            $tagih = round((float) $g->sum(fn ($a) => $a->total()), 2);
            $bayar = round((float) $pembayaran->where('angsuran.pinjaman.user_id', $uid)->sum('jumlah'), 2);

            return [
                'anggota' => $anggota,
                'tagihan' => $tagih,
                'pembayaran' => $bayar,
                'sisa' => round($tagih - $bayar, 2),
                'metode' => $g->first()->pinjaman?->metode_bayar,
            ];
        })->values();

        return [
            'bulan' => $this->bulan($bulan),
            'dari' => $awal,
            'sampai' => $akhir,
            'rows' => $perAnggota,
            'pembayaran' => $pembayaran,
            'per_sumber' => $pembayaran->groupBy('sumber')->map(fn ($g) => round((float) $g->sum('jumlah'), 2)),
            'total_tagihan' => round((float) $perAnggota->sum('tagihan'), 2),
            'total_pembayaran' => round((float) $perAnggota->sum('pembayaran'), 2),
            'total_sisa' => round((float) $perAnggota->sum('sisa'), 2),
            'bayar_sendiri' => round((float) $perAnggota->where('metode', 'bayar_sendiri')->sum('pembayaran'), 2),
        ];
    }

    public function kasMasukKeluar(int $tahun): array
    {
        [$awal, $akhir] = $this->tahun($tahun);
        $entries = KasTransaksi::where('unit', 'simpan_pinjam')
            ->whereBetween('occurred_at', [$awal, $akhir])
            ->get();

        $masuk = [];
        $keluar = [];
        for ($m = 1; $m <= 12; $m++) {
            $masuk[$m] = [];
            $keluar[$m] = [];
            foreach (array_keys(self::KAS_MASUK) as $k) {
                $masuk[$m][$k] = round((float) $entries->where('arah', 'masuk')->where('kategori', $k)
                    ->filter(fn ($e) => $e->occurred_at->month === $m)->sum('amount'), 2);
            }
            foreach (array_keys(self::KAS_KELUAR) as $k) {
                $keluar[$m][$k] = round((float) $entries->where('arah', 'keluar')->where('kategori', $k)
                    ->filter(fn ($e) => $e->occurred_at->month === $m)->sum('amount'), 2);
            }
        }

        $masukTotal = collect($masuk)->map(fn ($r) => array_sum($r));
        $keluarTotal = collect($keluar)->map(fn ($r) => array_sum($r));

        return [
            'tahun' => $tahun,
            'masuk' => $masuk,
            'keluar' => $keluar,
            'masuk_total' => $masukTotal,
            'keluar_total' => $keluarTotal,
            'total_masuk' => round((float) $masukTotal->sum(), 2),
            'total_keluar' => round((float) $keluarTotal->sum(), 2),
            'pajak_bulan' => collect($masuk)->map(fn ($r) => round($r['bunga_pinjaman'] + $r['administrasi_pinjaman'] + $r['bunga_pelunasan'] + $r['penerimaan_lain'], 2)),
        ];
    }

    public function mutasiKas(int $tahun): array
    {
        $kas = $this->kasMasukKeluar($tahun);
        $saldo = (float) (KasSaldoAwal::where('tahun', $tahun)->where('unit', 'simpan_pinjam')->value('jumlah') ?? 0);
        $rows = [];
        foreach (range(1, 12) as $m) {
            $masuk = (float) $kas['masuk_total'][$m];
            $keluar = (float) $kas['keluar_total'][$m];
            $saldo = round($saldo + $masuk - $keluar, 2);
            $rows[] = ['bulan' => Carbon::create($tahun, $m, 1), 'masuk' => $masuk, 'keluar' => $keluar, 'saldo' => $saldo];
        }

        $fisik = KasFisik::whereYear('tanggal', $tahun)->orderBy('tanggal')->get();
        $saldoBuku = $rows === [] ? 0 : (float) end($rows)['saldo'];

        return [
            'tahun' => $tahun,
            'saldo_awal' => (float) (KasSaldoAwal::where('tahun', $tahun)->where('unit', 'simpan_pinjam')->value('jumlah') ?? 0),
            'rows' => $rows,
            'fisik' => $fisik,
            'fisik_total' => round((float) $fisik->sum('jumlah'), 2),
            'selisih_fisik' => round($saldoBuku - (float) $fisik->sum('jumlah'), 2),
        ];
    }

    // ------------------------------------------------------------ Pertokoan

    public function stockKategori(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $akhir = $awal->copy()->endOfMonth();
        $base = $this->inventory->rentang($awal, $akhir);

        $sales = OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('products', 'order_details.product_id', '=', 'products.product_id')
            ->whereBetween('orders.order_date', [$awal, $akhir])
            ->selectRaw('products.product_id, SUM(order_details.quantity) as qty, SUM(order_details.quantity * order_details.unit_price) as value, SUM(order_details.quantity * COALESCE(order_details.unit_cost, products.harga_beli)) as hpp')
            ->groupBy('products.product_id')
            ->get()
            ->keyBy('product_id');

        $purchases = ProductBatch::whereBetween('received_at', [$awal, $akhir])
            ->selectRaw('product_id, SUM(qty_received) as qty, SUM(qty_received * unit_cost) as value')
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        $categories = [];
        foreach ($base['per_product'] as $line) {
            $p = $line['product'];
            $cat = $p->category?->category_name ?? 'Tanpa Kategori';
            $sale = $sales->get($p->product_id);
            $buy = $purchases->get($p->product_id);
            $categories[$cat][] = [
                'product' => $p,
                'opening_qty' => $line['opening_qty'],
                'opening_value' => $line['opening_value'],
                'buy_qty' => (int) ($buy->qty ?? 0),
                'buy_value' => (float) ($buy->value ?? 0),
                'buy_price' => ($buy->qty ?? 0) > 0 ? (float) $buy->value / (float) $buy->qty : 0,
                'sale_qty' => max(0, (int) ($sale->qty ?? 0) - $line['retur_qty']),
                'sale_value' => max(0, (float) ($sale->value ?? 0) - $line['retur']),
                'sale_price' => ($sale->qty ?? 0) > 0 ? (float) $sale->value / (float) $sale->qty : 0,
                'retur_anggota_qty' => $line['retur_qty'],
                'hpp_sold' => (float) ($sale->hpp ?? 0),
                'retur_supplier_qty' => $line['supplier_qty'],
                'retur_supplier_value' => $line['supplier'],
                'hapus_qty' => $line['hapus_qty'],
                'hapus_value' => $line['penghapusan'],
                'opname_qty' => $line['opname_qty'],
                'opname_value' => $line['opname'],
                'closing_qty' => $line['akhir_qty'],
                'closing_value' => $line['akhir_value'],
                'closing_price' => $line['akhir_qty'] > 0 ? $line['akhir_value'] / $line['akhir_qty'] : 0,
                'retur_anggota_value' => $line['retur'],
            ];
        }

        ksort($categories);

        return ['bulan' => $awal, 'categories' => $categories, 'summary' => $base];
    }

    public function pembelianBatch(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $akhir = $awal->copy()->endOfMonth();

        $rows = ProductBatch::with(['product.category', 'receipt'])
            ->whereBetween('received_at', [$awal, $akhir])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->map(function (ProductBatch $batch) {
                $qty = (int) $batch->qty_received;
                $cost = (float) $batch->unit_cost;

                return [
                    'batch' => $batch,
                    'tanggal' => $batch->received_at,
                    'produk' => $batch->product?->product_name ?? '-',
                    'kategori' => $batch->product?->category?->category_name ?? 'Tanpa Kategori',
                    'batch_id' => $batch->id,
                    'supplier' => $batch->receipt?->supplier_name ?? '-',
                    'kedaluwarsa' => $batch->expiry_date,
                    'qty_beli' => $qty,
                    'qty_sisa' => (int) $batch->qty_remaining,
                    'harga_kulak' => $cost,
                    'total' => round($qty * $cost, 2),
                    'catatan' => $batch->receipt?->note ?? '-',
                ];
            })->values();

        return [
            'bulan' => $awal,
            'rows' => $rows,
            'total_qty' => (int) $rows->sum('qty_beli'),
            'total_nilai' => round((float) $rows->sum('total'), 2),
        ];
    }

    public function labaPertokoan(string $bulan): array
    {
        $stock = $this->stockKategori($bulan);
        $rows = [];
        foreach ($stock['categories'] as $category => $lines) {
            $opening = array_sum(array_column($lines, 'opening_value'));
            $buy = array_sum(array_column($lines, 'buy_value')) - array_sum(array_column($lines, 'retur_supplier_value'));
            $closing = array_sum(array_column($lines, 'closing_value'));
            $sales = array_sum(array_column($lines, 'sale_value'));
            $hppSold = array_sum(array_column($lines, 'hpp_sold'));
            $loss = array_sum(array_column($lines, 'hapus_value')) + array_sum(array_column($lines, 'opname_value'));
            $retur = array_sum(array_column($lines, 'retur_anggota_value'));
            $hpp = $opening + $buy - $closing;

            $rows[] = [
                'kategori' => $category,
                'opening' => $opening,
                'buy' => $buy,
                'available' => $opening + $buy,
                'hpp' => $hpp,
                'closing' => $closing,
                'sales' => $sales,
                'laba' => $sales - $hpp,
                'hpp_sold' => $hppSold,
                'loss' => $loss,
                'retur' => $retur,
                'selisih_hpp' => round($hpp - ($hppSold - $retur + $loss), 2),
            ];
        }

        return ['bulan' => $stock['bulan'], 'rows' => $rows, 'total' => [
            'opening' => array_sum(array_column($rows, 'opening')),
            'buy' => array_sum(array_column($rows, 'buy')),
            'available' => array_sum(array_column($rows, 'available')),
            'hpp' => array_sum(array_column($rows, 'hpp')),
            'closing' => array_sum(array_column($rows, 'closing')),
            'sales' => array_sum(array_column($rows, 'sales')),
            'laba' => array_sum(array_column($rows, 'laba')),
        ]];
    }

    public function rekapOpname(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $opname = StockOpname::with(['lines.product', 'lines.batch'])
            ->where('period', $awal->format('Y-m'))
            ->where('status', 'approved')
            ->latest('approved_at')
            ->first();

        if (! $opname) {
            return ['bulan' => $awal, 'opname' => null, 'rows' => collect()];
        }

        $rows = $opname->lines->groupBy('product_id')->map(function ($lines) {
            $product = $lines->first()->product;
            $qty = (int) $lines->sum(fn ($l) => (int) ($l->counted_qty ?? $l->system_qty));
            $avgCost = $lines->sum(fn ($l) => (float) ($l->batch?->unit_cost ?? 0) * (int) ($l->counted_qty ?? 0));
            $unitCost = $qty > 0 && $avgCost > 0 ? $avgCost / $qty : (float) $product?->harga_beli;

            return [
                'product' => $product,
                'qty' => $qty,
                'harga_beli' => $unitCost,
                'harga_jual' => (float) ($product?->harga_jual ?? 0),
            ];
        })->values();

        return ['bulan' => $awal, 'opname' => $opname, 'rows' => $rows];
    }

    // ----------------------------------------------------------- Perkantoran

    public function tagihanKantor(string $bulan, int $bagianId): array
    {
        $awal = $this->bulan($bulan);
        $bagian = Bagian::with('kepala', 'induk')->findOrFail($bagianId);
        $piutang = Piutang::where('bagian_id', $bagianId)
            ->whereBetween('created_at', [$awal, $awal->copy()->endOfMonth()])
            ->with(['bagian'])
            ->get();
        $prevAwal = $awal->copy()->subMonthNoOverflow()->startOfMonth();
        $prevPiutang = Piutang::where('bagian_id', $bagianId)
            ->whereBetween('created_at', [$prevAwal, $prevAwal->copy()->endOfMonth()])
            ->with(['bagian'])
            ->get();

        return $this->formatTagihanKantor($awal, $bagian, $piutang, $prevPiutang);
    }

    public function tagihanKantorByPeriod(string $period, int $bagianId): array
    {
        $awal = $this->bulan($period);
        $bagian = Bagian::with('kepala', 'induk')->findOrFail($bagianId);
        $piutang = Piutang::tagihan()
            ->where('bagian_id', $bagianId)
            ->whereNull('user_id')
            ->where('period', $period)
            ->with(['bagian'])
            ->orderBy('id')
            ->get();
        $prevPeriod = $awal->copy()->subMonthNoOverflow()->format('Y-m');
        $prevPiutang = Piutang::tagihan()
            ->where('bagian_id', $bagianId)
            ->whereNull('user_id')
            ->where('period', $prevPeriod)
            ->with(['bagian'])
            ->orderBy('id')
            ->get();

        return $this->formatTagihanKantor($awal, $bagian, $piutang, $prevPiutang, $period.' (cut-off 16–15)');
    }

    private function formatTagihanKantor(Carbon $awal, Bagian $bagian, Collection $piutang, Collection $prevPiutang, ?string $periodeLabel = null): array
    {
        $rows = $this->mapItemsKantor($piutang);
        $prev = $this->mapItemsKantor($prevPiutang);

        $sections = [
            'fotocopy' => $rows->where('jenis', 'fotocopy')->values(),
            'konsumsi' => $rows->where('jenis', 'konsumsi')->values(),
            'atk' => $rows->where('jenis', 'atk')->values(),
        ];
        $totals = collect($sections)->map(fn ($s) => round((float) $s->sum('total'), 2));
        $prevTotals = [
            'fotocopy' => round((float) $prev->where('jenis', 'fotocopy')->sum('total'), 2),
            'konsumsi' => round((float) $prev->where('jenis', 'konsumsi')->sum('total'), 2),
            'atk' => round((float) $prev->where('jenis', 'atk')->sum('total'), 2),
        ];

        $penyesuaian = $piutang->filter(fn (Piutang $p) => $p->source_type !== 'pembelian')->values();
        $penyesuaianTotal = round((float) $penyesuaian->sum('amount'), 2);

        return [
            'bulan' => $awal,
            'periode_label' => $periodeLabel,
            'bagian' => $bagian,
            'sections' => $sections,
            'totals' => $totals,
            'prev' => $prevTotals,
            'delta' => [
                'fotocopy' => round($totals['fotocopy'] - $prevTotals['fotocopy'], 2),
                'konsumsi' => round($totals['konsumsi'] - $prevTotals['konsumsi'], 2),
                'atk' => round($totals['atk'] - $prevTotals['atk'], 2),
            ],
            'penyesuaian' => $penyesuaian,
            'penyesuaian_total' => $penyesuaianTotal,
            'total' => round((float) $totals->sum() + $penyesuaianTotal, 2),
            'piutang' => round((float) $piutang->sum('amount'), 2),
        ];
    }

    public function rekapKantor(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $parents = Bagian::with(['anak', 'kepala'])->whereNull('induk_id')->where('is_active', true)->orderBy('nama')->get();
        $rows = $parents->map(function (Bagian $b) use ($awal) {
            $ids = collect([$b->id])->merge($b->anak->pluck('id'))->all();
            $items = $this->itemsKantor($awal, $awal->copy()->endOfMonth(), $ids);
            $foto = round((float) $items->where('jenis', 'fotocopy')->sum('total'), 2);
            $kons = round((float) $items->where('jenis', 'konsumsi')->sum('total'), 2);
            $atk = round((float) $items->where('jenis', 'atk')->sum('total'), 2);

            return ['bagian' => $b, 'fotocopy' => $foto, 'konsumsi' => $kons, 'atk' => $atk, 'total' => round($foto + $kons + $atk, 2), 'anak' => $b->anak];
        });

        return ['bulan' => $awal, 'rows' => $rows, 'total' => round((float) $rows->sum('total'), 2)];
    }

    public function rekapMataAnggaran(string $bulan): array
    {
        $awal = $this->bulan($bulan);
        $anggaran = MataAnggaran::where('is_active', true)->orderBy('kode')->get();
        $parents = Bagian::whereNull('induk_id')->where('is_active', true)->orderBy('nama')->get();

        $rows = $parents->map(function (Bagian $b) use ($awal, $anggaran) {
            $ids = collect([$b->id])->merge($b->anak->pluck('id'))->all();
            $items = $this->itemsKantor($awal, $awal->copy()->endOfMonth(), $ids);
            $values = [];
            foreach ($anggaran as $a) {
                $values[$a->kode] = round((float) $items->where('kode', $a->kode)->sum('total'), 2);
            }
            $total = round((float) $items->sum('total'), 2);

            return [
                'bagian' => $b,
                'values' => $values,
                'total' => $total,
                'kroscek' => round($total - array_sum($values), 2),
                'unclassified' => round((float) $items->whereNull('kode')->sum('total'), 2),
            ];
        });

        return ['bulan' => $awal, 'anggaran' => $anggaran, 'rows' => $rows];
    }

    private function itemsKantor(Carbon $awal, Carbon $akhir, int|array $bagianIds): Collection
    {
        $ids = is_array($bagianIds) ? $bagianIds : [$bagianIds];
        $piutang = Piutang::whereIn('bagian_id', $ids)
            ->whereBetween('created_at', [$awal, $akhir])
            ->with(['bagian'])
            ->get();

        return $this->mapItemsKantor($piutang);
    }

    private function mapItemsKantor(Collection $piutang): Collection
    {
        $payments = \App\Models\Payment::with(['order.orderDetails.product.mataAnggaran', 'order.peminta'])
            ->whereIn('payment_id', $piutang->where('source_type', 'pembelian')->pluck('source_id'))
            ->get()
            ->keyBy('payment_id');

        $rows = collect();
        foreach ($piutang as $p) {
            if ($p->source_type !== 'pembelian') {
                continue;
            }
            $payment = $payments->get($p->source_id);
            if (! $payment?->order) {
                continue;
            }
            foreach ($payment->order->orderDetails as $detail) {
                $product = $detail->product;
                $jenis = $product?->jenis_permintaan;
                if (! $jenis) {
                    $jenis = $product?->category?->jenis_piutang === 'pertokoan' ? null : 'atk';
                }
                if (! in_array($jenis, ['fotocopy', 'konsumsi', 'atk'], true)) {
                    $jenis = 'atk';
                }
                $peruntukan = $payment->order->peruntukan;
                $kode = match (true) {
                    $jenis === 'fotocopy' => '96.02.12',
                    $jenis === 'konsumsi' && $peruntukan === 'rapat' => '96.02.51',
                    $jenis === 'konsumsi' && $peruntukan === 'tamu' => '96.02.52',
                    $jenis === 'konsumsi' => $product?->mataAnggaran?->kode,
                    default => $product?->mataAnggaran?->kode,
                };
                $rows->push([
                    'tanggal' => $p->created_at,
                    'peminta' => $payment->order->pemintaLabel(),
                    'barang' => $product?->product_name ?? '-',
                    'jenis' => $jenis,
                    'peruntukan' => $peruntukan,
                    'qty' => (int) $detail->quantity,
                    'harga' => (float) $detail->unit_price,
                    'total' => round((float) $detail->quantity * (float) $detail->unit_price, 2),
                    'kode' => $kode,
                    'keterangan' => $p->keterangan,
                ]);
            }
        }

        return $rows->sortBy('tanggal')->values();
    }

    // --------------------------------------------------- Tagihan karyawan

    public function rekapTagihanKaryawan(string $bulan): array
    {
        $base = $this->bulan($bulan);
        [$awal, $akhir] = $this->jendelaCutoff($base);

        $orders = \App\Models\Order::with(['pembeli', 'orderDetails.product.category', 'payments'])
            ->whereBetween('order_date', [$awal, $akhir])
            ->whereHas('payments', fn ($q) => $q->where('payment_method', 'potong_gaji'))
            ->whereNull('peminta_user_id')
            ->get();

        // Penyesuaian (retur, koreksi) ada di buku besar yang sama dengan belanja
        // (ADR-0003); tanpa ini retur tetap tercatat sebagai tagihan penuh.
        $adjustments = Piutang::with('user')
            ->where('source_type', 'penyesuaian')
            ->whereNotNull('user_id')
            ->whereBetween('created_at', [$awal, $akhir])
            ->get()
            ->groupBy('user_id');

        $rows = $orders->groupBy(fn ($o) => $o->pembeli_user_id)->map(function ($g, $uid) use ($adjustments) {
            $user = $g->first()->pembeli;
            $days = [];
            foreach ($g as $order) {
                $day = Carbon::parse($order->order_date)->day;
                foreach ($order->orderDetails as $detail) {
                    $jenis = $detail->product?->category?->jenis_piutang ?? 'pertokoan';
                    $days[$day][$jenis] = round(($days[$day][$jenis] ?? 0) + (float) $detail->quantity * (float) $detail->unit_price, 2);
                    $days[$day]['items'][] = $detail->product?->product_name;
                }
            }
            $adjust = $adjustments->pull($uid, collect());
            $this->addAdjustmentsToDays($days, $adjust);

            return [
                'user' => $user,
                'days' => $days,
                'total' => round((float) $g->sum(fn ($o) => (float) ($o->payments?->payment_amount ?? 0)) + (float) $adjust->sum('amount'), 2),
            ];
        })->values();

        // Anggota yang hanya punya penyesuaian di jendela ini (mis. retur belanja periode lalu).
        $adjustmentOnly = $adjustments->map(function ($adjust) {
            $days = [];
            $this->addAdjustmentsToDays($days, $adjust);

            return ['user' => $adjust->first()->user, 'days' => $days, 'total' => round((float) $adjust->sum('amount'), 2)];
        })->values();

        $rows = $rows->concat($adjustmentOnly)->values();

        return ['bulan' => $base, 'dari' => $awal, 'sampai' => $akhir, 'rows' => $rows, 'total' => round((float) $rows->sum('total'), 2)];
    }

    private function addAdjustmentsToDays(array &$days, Collection $adjustments): void
    {
        foreach ($adjustments as $row) {
            $day = Carbon::parse($row->created_at)->day;
            $days[$day]['pertokoan'] = round(($days[$day]['pertokoan'] ?? 0) + (float) $row->amount, 2);
            $days[$day]['items'][] = $row->keterangan ?? $row->sourceLabel();
        }
    }

    public function tagihanKaryawan(string $bulan, int $userId): array
    {
        $base = $this->bulan($bulan);
        [$awal, $akhir] = $this->jendelaCutoff($base);
        $user = User::findOrFail($userId);

        $opening = Piutang::tagihan()->where('user_id', $userId)->where('status', 'belum_lunas')
            ->where('created_at', '<', $awal)->sum('amount');

        $piutang = Piutang::tagihan()->where('user_id', $userId)
            ->whereBetween('created_at', [$awal, $akhir])->orderBy('created_at')->get();
        $payments = \App\Models\Payment::with(['order.orderDetails.product.category'])
            ->whereIn('payment_id', $piutang->where('source_type', 'pembelian')->pluck('source_id'))
            ->get()->keyBy('payment_id');

        $rows = collect();
        $balance = (float) $opening;
        foreach ($piutang as $p) {
            $payment = $payments->get($p->source_id);
            if ($payment?->order) {
                foreach ($payment->order->orderDetails as $detail) {
                    $amount = (float) $detail->quantity * (float) $detail->unit_price;
                    $balance += $amount;
                    $rows->push([
                        'tanggal' => $payment->order->order_date,
                        'barang' => $detail->product?->product_name,
                        'jenis' => $detail->product?->category?->jenis_piutang ?? 'pertokoan',
                        'jumlah' => $amount,
                        'pembayaran' => 0,
                        'sisa' => $balance,
                    ]);
                }
            } else {
                $balance += (float) $p->amount;
                $rows->push([
                    'tanggal' => $p->created_at,
                    'barang' => $p->keterangan ?? $p->sourceLabel(),
                    'jenis' => 'pertokoan',
                    'jumlah' => (float) $p->amount,
                    'pembayaran' => 0,
                    'sisa' => $balance,
                ]);
            }
        }

        $settlements = TagihanPelunasan::where('user_id', $userId)
            ->whereBetween('paid_at', [$awal, $akhir])->orderBy('paid_at')->get();
        foreach ($settlements as $s) {
            $balance -= (float) $s->amount;
            $rows->push([
                'tanggal' => $s->paid_at,
                'barang' => 'Pembayaran tagihan',
                'jenis' => '',
                'jumlah' => 0,
                'pembayaran' => (float) $s->amount,
                'sisa' => $balance,
            ]);
        }

        return [
            'bulan' => $base, 'dari' => $awal, 'sampai' => $akhir, 'user' => $user,
            'opening' => (float) $opening, 'rows' => $rows->sortBy('tanggal')->values(),
            'pembayaran' => round((float) $settlements->sum('amount'), 2), 'sisa' => round($balance, 2),
        ];
    }
}
