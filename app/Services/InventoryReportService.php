<?php

namespace App\Services;

use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Models\StockMovement;
use App\Models\TagihanPelunasan;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class InventoryReportService
{
    /** Daily operational stock report (spec §7.5). */
    public function harian(CarbonInterface $tanggal): array
    {
        $end = Carbon::instance($tanggal)->endOfDay();

        $salesByMethod = Payment::whereBetween('payment_date', [Carbon::instance($tanggal)->startOfDay(), $end])
            ->selectRaw('payment_method, SUM(payment_amount) as total, COUNT(*) as jumlah')
            ->groupBy('payment_method')
            ->get();

        $profit = (float) OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->join('products', 'order_details.product_id', '=', 'products.product_id')
            ->whereBetween('orders.order_date', [Carbon::instance($tanggal)->startOfDay(), $end])
            ->sum(\DB::raw('(order_details.unit_price - COALESCE(order_details.unit_cost, products.harga_beli)) * order_details.quantity'));

        $newTagihan = (float) Piutang::tagihan()->whereDate('created_at', $tanggal)->sum('amount');
        $pelunasan = (float) TagihanPelunasan::whereDate('paid_at', $tanggal)->sum('amount');

        $retur = ReturnItem::with(['product', 'batch', 'piutang'])
            ->whereDate('occurred_at', $tanggal)
            ->get();

        $penghapusan = (float) StockMovement::where('type', 'penghapusan')
            ->whereDate('occurred_at', $tanggal)
            ->sum(\DB::raw('ABS(qty) * unit_cost'));

        return [
            'tanggal' => Carbon::instance($tanggal),
            'penjualan' => $salesByMethod,
            'laba' => $profit,
            'tagihan_baru' => $newTagihan,
            'pelunasan' => $pelunasan,
            'retur' => $retur,
            'penghapusan' => $penghapusan,
            'kedaluwarsa' => $this->expiringBatches($end),
        ];
    }

    /** Monthly Rekap Persediaan (spec §7.5). */
    public function bulanan(int $bulan, int $tahun): array
    {
        $start = Carbon::create($tahun, $bulan, 1)->startOfDay();

        return $this->rentang($start, $start->copy()->endOfMonth());
    }

    /**
     * Rekap untuk rentang tanggal apa pun. Semua angka dihitung pada akhir
     * periode: stok akhir = seluruh pergerakan sampai `$end`, bukan stok hari ini.
     */
    public function rentang(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $start = Carbon::instance($dari)->startOfDay();
        $end = Carbon::instance($sampai)->endOfDay();

        $perProduct = [];
        $movementsByProduct = StockMovement::where('occurred_at', '<=', $end)
            ->get()
            ->groupBy('product_id');
        $receivedByProduct = ProductBatch::where('received_at', '<=', $end)
            ->selectRaw('product_id, SUM(qty_received) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        foreach (Product::with('category')->orderBy('product_name')->get() as $product) {
            $upToEnd = $movementsByProduct->get($product->product_id, collect());
            $before = $upToEnd->filter(fn ($m) => $m->occurred_at->lt($start));
            $period = $upToEnd->filter(fn ($m) => $m->occurred_at->gte($start));

            $openingQty = (int) $before->sum('qty');
            $openingValue = $this->signedValue($before);

            $masukQty = (int) $period->where('type', 'masuk')->sum('qty');
            $keluarQty = abs((int) $period->where('type', 'keluar')->sum('qty'));
            $returQty = (int) $period->where('type', 'retur_anggota')->sum('qty');
            $supplierQty = abs((int) $period->where('type', 'retur_supplier')->sum('qty'));
            $hapusQty = abs((int) $period->where('type', 'penghapusan')->sum('qty'));
            $opnameQty = (int) $period->where('type', 'opname')->sum('qty');

            $masuk = $period->where('type', 'masuk')->sum(fn ($m) => $m->qty * $m->unit_cost);
            $keluar = $period->where('type', 'keluar')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $retur = $period->where('type', 'retur_anggota')->sum(fn ($m) => $m->qty * $m->unit_cost);
            $supplier = $period->where('type', 'retur_supplier')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $hapus = $period->where('type', 'penghapusan')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $opname = $period->where('type', 'opname')->sum(fn ($m) => $m->qty * $m->unit_cost);

            // Stok akhir (layak jual) = buku pergerakan sampai akhir periode.
            $akhirQty = (int) $upToEnd->sum('qty');
            $akhirNilai = $this->signedValue($upToEnd);

            // Fisik = barang yang pernah diterima sampai akhir periode, dikurangi
            // yang keluar, ditambah retur anggota. Barang tidak layak jual tetap
            // pernah berada di gudang (penghapusan tidak mengubah definisi ini).
            $receivedQty = (int) ($receivedByProduct[$product->product_id] ?? 0);
            $soldQty = abs((int) $upToEnd->where('type', 'keluar')->sum('qty'));
            $supplierTotal = abs((int) $upToEnd->where('type', 'retur_supplier')->sum('qty'));
            $returTotal = (int) $upToEnd->where('type', 'retur_anggota')->sum('qty');
            $fisikQty = $receivedQty - $soldQty - $supplierTotal + $returTotal;

            if ($openingQty === 0 && $masukQty === 0 && $keluarQty === 0 && $returQty === 0
                && $supplierQty === 0 && $hapusQty === 0 && $opnameQty === 0 && $akhirQty === 0) {
                continue;
            }

            $perProduct[] = [
                'product' => $product,
                'opening_qty' => $openingQty,
                'opening_value' => $openingValue,
                'masuk_qty' => $masukQty,
                'masuk' => $masuk,
                'keluar_qty' => $keluarQty,
                'keluar' => $keluar,
                'retur_qty' => $returQty,
                'retur' => $retur,
                'supplier_qty' => $supplierQty,
                'supplier' => $supplier,
                'hapus_qty' => $hapusQty,
                'penghapusan' => $hapus,
                'opname_qty' => $opnameQty,
                'opname' => $opname,
                'akhir_qty' => $akhirQty,
                'akhir_value' => $akhirNilai,
                'fisik_qty' => max(0, $fisikQty),
            ];
        }

        $returns = ReturnItem::with(['product', 'batch', 'piutang'])
            ->whereBetween('occurred_at', [$start, $end])
            ->orderBy('occurred_at')
            ->get();

        // Setiap retur tidak layak sudah menulis movement penghapusan; daftar
        // kerugian diambil dari movement agar tidak dihitung dua kali.
        $losses = StockMovement::where('type', 'penghapusan')
            ->with('product.category')
            ->whereBetween('occurred_at', [$start, $end])
            ->get()
            ->map(fn ($m) => [
                'tanggal' => $m->occurred_at,
                'product' => $m->product?->product_name,
                'kategori' => $m->product?->category?->category_name,
                'qty' => abs($m->qty),
                'nilai' => abs($m->qty) * $m->unit_cost,
                'alasan' => $m->reason,
            ])->sortByDesc('tanggal')->values();

        return [
            'bulan' => $start,
            'dari' => $start,
            'sampai' => $end,
            'opening_value' => array_sum(array_column($perProduct, 'opening_value')),
            'masuk' => array_sum(array_column($perProduct, 'masuk')),
            'keluar' => array_sum(array_column($perProduct, 'keluar')),
            'retur_value' => array_sum(array_column($perProduct, 'retur')),
            'supplier_value' => array_sum(array_column($perProduct, 'supplier')),
            'penghapusan' => array_sum(array_column($perProduct, 'penghapusan')),
            'opname_value' => array_sum(array_column($perProduct, 'opname')),
            'akhir_value' => array_sum(array_column($perProduct, 'akhir_value')),
            'kerugian' => $losses->sum('nilai'),
            'per_product' => $perProduct,
            'kedaluwarsa' => $this->expiringBatches($end),
            'retur' => $returns,
            'kerugian_detail' => $losses,
        ];
    }

    /**
     * Batches expiring within each product's own warning window, measured from
     * the report date. Remaining quantity is also as of that date, so batches
     * sold after the period do not reappear as stock.
     */
    public function expiringBatches(?CarbonInterface $asOf = null): Collection
    {
        $asOf = $asOf ? Carbon::instance($asOf) : now();
        $asOfDay = $asOf->copy()->startOfDay();

        $batches = ProductBatch::with('product')
            ->whereNotNull('expiry_date')
            ->orderBy('expiry_date')
            ->get();

        $remaining = StockMovement::whereIn('batch_id', $batches->pluck('id'))
            ->where('occurred_at', '<=', $asOf)
            ->selectRaw('batch_id, SUM(qty) as total')
            ->groupBy('batch_id')
            ->pluck('total', 'batch_id');

        return $batches
            ->map(function (ProductBatch $batch) use ($asOf, $remaining) {
                $sisa = (int) ($remaining[$batch->id] ?? 0);
                $asOfDay = Carbon::instance($asOf)->startOfDay();

                return [
                    'batch' => $batch,
                    'product' => $batch->product,
                    'days_left' => (int) $asOfDay->diffInDays($batch->expiry_date->copy()->startOfDay(), false),
                    'expired' => $batch->expiry_date->lt($asOfDay),
                    'value' => $sisa * $batch->unit_cost,
                    'remaining' => $sisa,
                ];
            })
            ->filter(function (array $row) use ($asOfDay) {
                $warningDays = (int) ($row['product']?->expiry_warning_days ?? 30);

                return $row['remaining'] > 0
                    && $row['batch']->expiry_date->lte($asOfDay->copy()->addDays($warningDays));
            })
            ->values();
    }

    private function signedValue(Collection $movements): float
    {
        return (float) $movements->sum(fn ($m) => $m->qty * $m->unit_cost);
    }
}
