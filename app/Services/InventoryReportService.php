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
        $salesByMethod = Payment::whereDate('payment_date', $tanggal)
            ->selectRaw('payment_method, SUM(payment_amount) as total, COUNT(*) as jumlah')
            ->groupBy('payment_method')
            ->get();

        $profit = (float) OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.order_id')
            ->whereDate('orders.order_date', $tanggal)
            ->sum(\DB::raw('(order_details.unit_price - COALESCE(order_details.unit_cost, 0)) * order_details.quantity'));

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
            'kedaluwarsa' => $this->expiringBatches($tanggal),
        ];
    }

    /** Monthly Rekap Persediaan (spec §7.5). */
    public function bulanan(int $bulan, int $tahun): array
    {
        $start = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $movements = StockMovement::with(['product.category'])
            ->whereBetween('occurred_at', [$start, $end])
            ->get();

        $perProduct = [];

        foreach (Product::with('category')->orderBy('product_name')->get() as $product) {
            $productMovements = $movements->where('product_id', $product->product_id);
            $before = StockMovement::where('product_id', $product->product_id)
                ->where('occurred_at', '<', $start)
                ->get();

            $openingQty = (int) $before->sum('qty');
            $openingValue = $this->signedValue($before);
            $batches = ProductBatch::where('product_id', $product->product_id)->get();

            $masukQty = (int) $productMovements->where('type', 'masuk')->sum('qty');
            $keluarQty = abs((int) $productMovements->where('type', 'keluar')->sum('qty'));
            $returQty = (int) $productMovements->where('type', 'retur_anggota')->sum('qty');
            $supplierQty = abs((int) $productMovements->where('type', 'retur_supplier')->sum('qty'));
            $hapusQty = abs((int) $productMovements->where('type', 'penghapusan')->sum('qty'));
            $opnameQty = (int) $productMovements->where('type', 'opname')->sum('qty');

            $masuk = $productMovements->where('type', 'masuk')->sum(fn ($m) => $m->qty * $m->unit_cost);
            $keluar = $productMovements->where('type', 'keluar')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $retur = $productMovements->where('type', 'retur_anggota')->sum(fn ($m) => $m->qty * $m->unit_cost);
            $supplier = $productMovements->where('type', 'retur_supplier')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $hapus = $productMovements->where('type', 'penghapusan')->sum(fn ($m) => abs($m->qty) * $m->unit_cost);
            $opname = $productMovements->where('type', 'opname')->sum(fn ($m) => $m->qty * $m->unit_cost);

            $akhirQty = (int) $batches->sum('qty_remaining');
            $akhirNilai = (float) $batches->sum(fn ($b) => $b->qty_remaining * $b->unit_cost);

            // Barang yang sudah tidak layak jual tetap pernah masuk gudang:
            // fisik = diterima - terjual - retur supplier (penghapusan belum
            // tentu keluar dari gudang, jadi tidak dikurangkan).
            $fisikQty = (int) $batches->sum('qty_received') - $keluarQty - $supplierQty;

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
        $losses = $movements->where('type', 'penghapusan')->map(fn ($m) => [
            'tanggal' => $m->occurred_at,
            'product' => $m->product?->product_name,
            'kategori' => $m->product?->category?->category_name,
            'qty' => abs($m->qty),
            'nilai' => abs($m->qty) * $m->unit_cost,
            'alasan' => $m->reason,
        ])->sortByDesc('tanggal')->values();

        return [
            'bulan' => $start,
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
     * the report date (default today).
     */
    public function expiringBatches(?CarbonInterface $asOf = null): Collection
    {
        $asOf = $asOf ? Carbon::instance($asOf)->startOfDay() : now()->startOfDay();

        return ProductBatch::with('product')
            ->where('qty_remaining', '>', 0)
            ->whereNotNull('expiry_date')
            ->orderBy('expiry_date')
            ->get()
            ->filter(function (ProductBatch $batch) use ($asOf) {
                $warningDays = (int) ($batch->product?->expiry_warning_days ?? 30);

                return $batch->expiry_date->lte($asOf->copy()->addDays($warningDays));
            })
            ->map(fn (ProductBatch $batch) => [
                'batch' => $batch,
                'product' => $batch->product,
                'days_left' => (int) $asOf->diffInDays($batch->expiry_date->startOfDay(), false),
                'expired' => $batch->expiry_date->lt($asOf),
                'value' => $batch->qty_remaining * $batch->unit_cost,
            ])
            ->values();
    }

    private function signedValue(Collection $movements): float
    {
        return (float) $movements->sum(fn ($m) => $m->qty * $m->unit_cost);
    }
}
