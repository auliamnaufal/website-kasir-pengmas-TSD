<?php

namespace App\Services;

use App\Models\KasTransaksi;
use App\Models\Product;
use App\Services\Laporan\UnitLaporan;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua query laporan/dashboard.
 *
 * Dua konsep dipisahkan (spec issue #18): `omset`/penjualan mencakup semua
 * metode termasuk Potong Gaji, sedangkan `kas_diterima` hanya arus kas tunai
 * yang benar-benar masuk. Laporan menerima rentang tanggal inklusif; laporan
 * Kasir dibatasi ke transaksi miliknya sendiri lewat `$kasirId`.
 */
class LaporanService
{
    /** @param iterable<UnitLaporan> $units */
    public function __construct(private iterable $units = []) {}

    /** Omset tiap unit usaha untuk rentang tanggal inklusif. */
    public function omsetPerUnit(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $hasil = [];
        foreach ($this->units as $unit) {
            $hasil[] = ['nama' => $unit->nama(), 'omset' => $unit->omset($dari, $sampai)];
        }

        return $hasil;
    }

    /** Ringkasan satu hari: penjualan, kas diterima, transaksi, keuntungan. */
    public function harian(CarbonInterface $tanggal, ?int $kasirId = null): array
    {
        return $this->rentang($tanggal, $tanggal, $kasirId);
    }

    /** Ringkasan rentang tanggal inklusif. */
    public function rentang(CarbonInterface $dari, CarbonInterface $sampai, ?int $kasirId = null): array
    {
        $start = Carbon::instance($dari)->startOfDay();
        $end = Carbon::instance($sampai)->endOfDay();

        return [
            'omset' => $this->penjualan($start, $end, $kasirId),
            'transaksi' => $this->jumlahTransaksi($start, $end, $kasirId),
            'keuntungan' => $this->keuntungan($start, $end, $kasirId),
            'kas_diterima' => $this->kasDiterima($start, $end, $kasirId),
            'per_kasir' => $this->perKasir($start, $end),
            'dari' => $start,
            'sampai' => $end,
        ];
    }

    /** Riwayat pembayaran pada rentang, dengan pembeli, peminta, dan Kasir. */
    public function riwayatTransaksi(CarbonInterface $dari, CarbonInterface $sampai, ?int $kasirId = null): Collection
    {
        $start = Carbon::instance($dari)->startOfDay();
        $end = Carbon::instance($sampai)->endOfDay();

        return DB::table('payments')
            ->join('orders', 'payments.order_id', '=', 'orders.order_id')
            ->leftJoin('users as kasir', 'payments.created_by', '=', 'kasir.user_id')
            ->leftJoin('users as pembeli', 'orders.pembeli_user_id', '=', 'pembeli.user_id')
            ->leftJoin('users as peminta', 'orders.peminta_user_id', '=', 'peminta.user_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
            ->select(
                'orders.order_date as time',
                'payments.payment_amount',
                'payments.payment_method',
                'payments.order_id',
                'payments.payment_id',
                'kasir.name as kasir',
                'pembeli.name as pembeli',
                'peminta.name as peminta',
                'orders.diminta_oleh',
            )
            ->orderBy('orders.order_date')
            ->get()
            ->each(function ($row) {
                $row->peminta = $row->peminta ?? $row->diminta_oleh;
            });
    }

    /** Baris item per pembayaran, untuk export rincian harian. */
    public function itemPenjualan(CarbonInterface $dari, CarbonInterface $sampai, ?int $kasirId = null): Collection
    {
        $start = Carbon::instance($dari)->startOfDay();
        $end = Carbon::instance($sampai)->endOfDay();

        return DB::table('order_details')
            ->join('products', 'order_details.product_id', '=', 'products.product_id')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('payments', 'payments.order_id', '=', 'orders.order_id')
            ->leftJoin('users as kasir', 'payments.created_by', '=', 'kasir.user_id')
            ->leftJoin('users as pembeli', 'orders.pembeli_user_id', '=', 'pembeli.user_id')
            ->leftJoin('users as peminta', 'orders.peminta_user_id', '=', 'peminta.user_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
            ->select(
                'orders.order_date as time',
                'orders.order_id',
                'products.product_name',
                'order_details.quantity',
                'order_details.unit_price',
                'payments.payment_method',
                'payments.payment_amount',
                'kasir.name as kasir',
                'pembeli.name as pembeli',
                'peminta.name as peminta',
                'orders.diminta_oleh',
            )
            ->orderBy('orders.order_date')
            ->orderBy('order_details.order_detail_id')
            ->get()
            ->each(function ($row) {
                $row->peminta = $row->peminta ?? $row->diminta_oleh;
            });
    }

    public function produkTerlaris(?CarbonInterface $sejak = null, int $limit = 10, ?int $kasirId = null): Collection
    {
        $query = Product::join('order_details', 'products.product_id', '=', 'order_details.product_id')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('payments', 'payments.order_id', '=', 'orders.order_id')
            ->select('products.product_name', DB::raw('SUM(order_details.quantity) as total_terjual'));

        if ($sejak) {
            $query->where('orders.order_date', '>=', $sejak);
        }

        if ($kasirId !== null) {
            $query->where('payments.created_by', $kasirId);
        }

        return $query->groupBy('products.product_name')
            ->orderBy('total_terjual', 'desc')
            ->limit($limit)
            ->get();
    }

    public function produkHampirHabis(int $batas = 10): Collection
    {
        return Product::where('quantity_in_stock', '<=', $batas)
            ->orderBy('quantity_in_stock', 'asc')
            ->get();
    }

    /** Data laporan bulanan toko (bulan kalender, bukan periode Tagihan). */
    public function bulanan(int $bulan, int $tahun, ?int $kasirId = null): array
    {
        $start = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();
        $bulanIni = fn ($q) => $q->whereBetween('orders.order_date', [$start, $end]);
        $bulanIniPembayaran = fn ($q) => $q->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($inner) => $inner->where('payments.created_by', $kasirId));

        $omset = $this->penjualan($start, $end, $kasirId);

        $trenOmsetHarian = $this->perHari(
            DB::table('payments')
                ->join('orders', 'payments.order_id', '=', 'orders.order_id')
                ->tap($bulanIniPembayaran)
                ->selectRaw('DATE(orders.order_date) as tanggal, SUM(payments.payment_amount) as total_omset')
                ->groupBy('tanggal')
                ->get()
        );

        return [
            'totalOmsetBulanIni' => $omset,
            'kasDiterimaBulanIni' => $this->kasDiterima($start, $end, $kasirId),
            'jumlahTransaksiBulanIni' => $this->jumlahTransaksi($start, $end, $kasirId),
            'totalPendapatanBersih' => $this->keuntungan($start, $end, $kasirId),
            'perKasir' => $this->perKasir($start, $end),
            'trenTransaksiHarian' => $this->perHari(
                DB::table('orders')
                    ->join('payments', 'payments.order_id', '=', 'orders.order_id')
                    ->tap($bulanIniPembayaran)
                    ->selectRaw('DATE(orders.order_date) as tanggal, COUNT(DISTINCT orders.order_id) as jumlah_transaksi')
                    ->groupBy('tanggal')
                    ->get()
            ),
            'trenOmsetHarian' => $trenOmsetHarian,
            'trenKeuntunganHarian' => $this->perHari(
                $this->queryItemProduk()
                    ->tap($bulanIni)
                    ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
                    ->selectRaw('DATE(orders.order_date) as tanggal, SUM((order_details.unit_price - COALESCE(order_details.unit_cost, products.harga_beli)) * order_details.quantity) as total_keuntungan')
                    ->groupBy('tanggal')
                    ->get()
            ),
            'persentaseMetodePembayaran' => $this->persentaseMetodePembayaran($bulanIniPembayaran),
            'penjualanPerKategori' => $this->queryItemProduk()
                ->join('categories', 'products.category_id', '=', 'categories.category_id')
                ->tap($bulanIni)
                ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
                ->select(
                    'categories.category_name',
                    DB::raw('SUM(order_details.quantity) as total_penjualan'),
                    DB::raw('SUM(order_details.quantity * order_details.unit_price) as total_omset')
                )
                ->groupBy('categories.category_name')
                ->orderBy('total_omset', 'desc')
                ->get(),
            // Rata-rata per hari yang ada transaksinya.
            'rataRataPenjualanHarian' => $trenOmsetHarian->count() > 0 ? $omset / $trenOmsetHarian->count() : 0,
            'produkReport' => $this->queryItemProduk()
                ->join('categories', 'products.category_id', '=', 'categories.category_id')
                ->tap($bulanIni)
                ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
                ->select(
                    'products.product_name',
                    'categories.category_name',
                    'products.harga_beli',
                    'products.harga_jual',
                    DB::raw('SUM(order_details.quantity) as total_terjual'),
                    DB::raw('SUM(order_details.quantity * order_details.unit_price) as total_omset'),
                    DB::raw('SUM((order_details.unit_price - COALESCE(order_details.unit_cost, products.harga_beli)) * order_details.quantity) as total_keuntungan')
                )
                ->groupBy('products.product_name', 'categories.category_name', 'products.harga_beli', 'products.harga_jual')
                ->orderBy('total_terjual', 'desc')
                ->get(),
        ];
    }

    /** Jumlah, nominal, dan persentase transaksi per metode bayar. */
    private function persentaseMetodePembayaran(callable $filter): Collection
    {
        $baris = DB::table('payments')
            ->join('orders', 'payments.order_id', '=', 'orders.order_id')
            ->tap($filter)
            ->select('payments.payment_method', DB::raw('COUNT(*) as jumlah'), DB::raw('SUM(payments.payment_amount) as total_nominal'))
            ->groupBy('payments.payment_method')
            ->get();

        $total = $baris->sum('jumlah');

        return $baris->map(function ($row) use ($total) {
            $row->persentase = $total > 0 ? round($row->jumlah * 100 / $total, 2) : 0;

            return $row;
        });
    }

    private function penjualan(Carbon $start, Carbon $end, ?int $kasirId): float
    {
        return (float) DB::table('payments')
            ->join('orders', 'payments.order_id', '=', 'orders.order_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
            ->sum('payments.payment_amount');
    }

    /** Hanya arus kas tunai yang benar-benar diterima; Potong Gaji/QRIS tidak masuk. */
    private function kasDiterima(Carbon $start, Carbon $end, ?int $kasirId): float
    {
        return (float) KasTransaksi::where('arah', 'masuk')
            ->whereBetween('occurred_at', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('created_by', $kasirId))
            ->sum('amount');
    }

    private function jumlahTransaksi(Carbon $start, Carbon $end, ?int $kasirId): int
    {
        return DB::table('orders')
            ->join('payments', 'payments.order_id', '=', 'orders.order_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
            ->distinct()
            ->count('orders.order_id');
    }

    /** Total penjualan per Kasir dari `payments.created_by`. */
    private function perKasir(Carbon $start, Carbon $end): Collection
    {
        return DB::table('payments')
            ->join('orders', 'payments.order_id', '=', 'orders.order_id')
            ->leftJoin('users as kasir', 'payments.created_by', '=', 'kasir.user_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->select(
                'payments.created_by as kasir_id',
                'kasir.name as kasir',
                DB::raw('COUNT(DISTINCT orders.order_id) as jumlah_transaksi'),
                DB::raw('SUM(payments.payment_amount) as total'),
            )
            ->groupBy('payments.created_by', 'kasir.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'kasir_id' => $row->kasir_id,
                'kasir' => $row->kasir ?? '-',
                'jumlah_transaksi' => (int) $row->jumlah_transaksi,
                'total' => (float) $row->total,
            ]);
    }

    private function keuntungan(Carbon $start, Carbon $end, ?int $kasirId): float
    {
        return (float) ($this->queryItemProduk()
            ->whereBetween('orders.order_date', [$start, $end])
            ->when($kasirId !== null, fn ($q) => $q->where('payments.created_by', $kasirId))
            ->selectRaw('SUM((order_details.unit_price - COALESCE(order_details.unit_cost, products.harga_beli)) * order_details.quantity) AS total')
            ->value('total') ?? 0);
    }

    /** order_details + products + orders + payments, dasar semua laporan per item. */
    private function queryItemProduk()
    {
        return DB::table('order_details')
            ->join('products', 'order_details.product_id', '=', 'products.product_id')
            ->join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('payments', 'payments.order_id', '=', 'orders.order_id');
    }

    /** Ubah kolom `tanggal` (Y-m-d) menjadi `day` (1-31) dan urutkan per hari. */
    private function perHari(Collection $baris): Collection
    {
        return $baris
            ->map(function ($row) {
                $row->day = Carbon::parse($row->tanggal)->day;

                return $row;
            })
            ->sortBy('day')
            ->values();
    }
}
