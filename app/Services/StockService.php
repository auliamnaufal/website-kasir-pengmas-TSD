<?php

namespace App\Services;

use App\Models\OrderDetail;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\StockReceipt;
use App\Models\TagihanPelunasan;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single gateway for every stock change (spec §7.2): the product cache and the
 * batch ledger only move together inside one transaction.
 */
class StockService
{
    public function __construct(
        private AuditLogger $audit,
        private KasService $kas,
    ) {}

    public function receive(
        Product $product,
        int $qty,
        float $unitCost,
        DateTimeInterface|string|null $expiryDate = null,
        ?StockReceipt $receipt = null,
        ?string $supplierName = null,
        ?string $note = null,
        ?DateTimeInterface $receivedAt = null,
    ): ProductBatch {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah penerimaan harus lebih dari nol.']);
        }

        $receivedAt = $receivedAt ? Carbon::instance($receivedAt) : now();

        return DB::transaction(function () use ($product, $qty, $unitCost, $expiryDate, $receipt, $supplierName, $note, $receivedAt) {
            $receipt ??= StockReceipt::create([
                'received_at' => $receivedAt,
                'supplier_name' => $supplierName,
                'note' => $note,
                'created_by' => auth()->id(),
            ]);

            $batch = ProductBatch::create([
                'product_id' => $product->product_id,
                'stock_receipt_id' => $receipt->id,
                'expiry_date' => $expiryDate ? Carbon::parse($expiryDate)->toDateString() : null,
                'qty_received' => $qty,
                'qty_remaining' => $qty,
                'unit_cost' => $unitCost,
                'received_at' => $receivedAt,
            ]);

            $this->recordMovement($product, $batch, 'masuk', $qty, $unitCost, null, 'stock_receipt', $receipt->id, $receivedAt);

            $product->increment('quantity_in_stock', $qty);

            $this->audit->record('stok.diterima', 'product_batches', $batch->id, null, [
                'product_id' => $product->product_id,
                'qty' => $qty,
                'unit_cost' => $unitCost,
                'expiry_date' => $batch->expiry_date?->toDateString(),
            ]);

            return $batch;
        });
    }

    /**
     * FEFO consumption. Returns the batch allocations used by the sale line.
     *
     * @return array<int, array{batch_id: int, qty: int, unit_cost: float}>
     */
    public function consume(Product $product, int $qty, string $referenceType, int $referenceId, ?DateTimeInterface $at = null): array
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah penjualan harus lebih dari nol.']);
        }

        $at = $at ? Carbon::instance($at) : now();

        return DB::transaction(function () use ($product, $qty, $referenceType, $referenceId, $at) {
            $batches = $this->fefoBatches($product, true);
            $remaining = $qty;
            $allocations = [];

            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, (int) $batch->qty_remaining);
                if ($take <= 0) {
                    continue;
                }

                $batch->decrement('qty_remaining', $take);
                $this->recordMovement($product, $batch, 'keluar', -$take, (float) $batch->unit_cost, null, $referenceType, $referenceId, $at);

                $allocations[] = [
                    'batch_id' => $batch->id,
                    'qty' => $take,
                    'unit_cost' => (float) $batch->unit_cost,
                ];
                $remaining -= $take;
            }

            if ($remaining > 0) {
                throw ValidationException::withMessages([
                    'products' => 'Stok batch tidak cukup untuk produk: '.$product->product_name,
                ]);
            }

            $product->decrement('quantity_in_stock', $qty);

            return $allocations;
        });
    }

    /**
     * Disposal of expired/damaged stock. When no batch is chosen the oldest
     * batches are written off first.
     *
     * @return float total cost written off
     */
    public function dispose(
        Product $product,
        int $qty,
        string $reason,
        ?int $batchId = null,
        string $referenceType = 'penghapusan',
        ?int $referenceId = null,
        ?DateTimeInterface $at = null,
    ): float {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah penghapusan harus lebih dari nol.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan penghapusan wajib diisi.']);
        }

        $at = $at ? Carbon::instance($at) : now();

        return DB::transaction(function () use ($product, $qty, $reason, $batchId, $referenceType, $referenceId, $at) {
            $batches = $batchId
                ? ProductBatch::where('id', $batchId)->where('product_id', $product->product_id)->lockForUpdate()->get()
                : $this->fefoBatches($product, true);

            $remaining = $qty;
            $totalCost = 0.0;

            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, (int) $batch->qty_remaining);
                if ($take <= 0) {
                    continue;
                }

                $batch->decrement('qty_remaining', $take);
                $this->recordMovement($product, $batch, 'penghapusan', -$take, (float) $batch->unit_cost, $reason, $referenceType, $referenceId, $at);

                $totalCost += $take * (float) $batch->unit_cost;
                $remaining -= $take;
            }

            if ($remaining > 0) {
                throw ValidationException::withMessages(['qty' => 'Stok batch tidak cukup untuk penghapusan.']);
            }

            $product->decrement('quantity_in_stock', $qty);

            $this->audit->record('stok.dihapuskan', 'products', $product->product_id, null, [
                'qty' => $qty,
                'reason' => $reason,
                'value' => $totalCost,
            ]);

            return $totalCost;
        });
    }

    public function returnAnggota(
        OrderDetail $detail,
        int $qty,
        bool $layakJual,
        string $reason,
        ?int $batchId = null,
        ?float $refundAmount = null,
        ?DateTimeInterface $at = null,
    ): ReturnItem {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah retur harus lebih dari nol.']);
        }

        $at = $at ? Carbon::instance($at) : now();

        return DB::transaction(function () use ($detail, $qty, $layakJual, $reason, $batchId, $refundAmount, $at) {
            // Serialize returns per sale line: the cap must be re-checked after
            // the lock so double submissions cannot refund twice.
            $detail = OrderDetail::whereKey($detail->getKey())->lockForUpdate()->firstOrFail();

            $alreadyReturned = (int) ReturnItem::where('order_detail_id', $detail->order_detail_id)
                ->whereNull('cancelled_at')
                ->sum('qty');

            if ($alreadyReturned + $qty > $detail->quantity) {
                throw ValidationException::withMessages(['qty' => 'Jumlah retur melebihi sisa yang belum diretur.']);
            }

            $detail->loadMissing(['product', 'order.payments']);

            $returnedByBatch = ReturnItem::where('order_detail_id', $detail->order_detail_id)
                ->whereNull('cancelled_at')
                ->whereNotNull('batch_id')
                ->selectRaw('batch_id, SUM(qty) as total')
                ->groupBy('batch_id')
                ->pluck('total', 'batch_id');

            $allocations = $detail->batches()->orderBy('id')->get();

            if ($batchId) {
                $allocation = $allocations->firstWhere('batch_id', $batchId);

                if (! $allocation) {
                    throw ValidationException::withMessages([
                        'batch_id' => 'Batch ini bukan bagian dari penjualan tersebut.',
                    ]);
                }
            } else {
                $allocation = $allocations->first(
                    fn ($item) => $item->qty - (int) ($returnedByBatch[$item->batch_id] ?? 0) >= $qty
                ) ?? $allocations->first();
            }

            if (! $allocation) {
                throw ValidationException::withMessages(['qty' => 'Baris penjualan ini tidak memiliki batch asal.']);
            }

            $available = $allocation->qty - (int) ($returnedByBatch[$allocation->batch_id] ?? 0);
            if ($qty > $available) {
                throw ValidationException::withMessages([
                    'qty' => 'Jumlah retur melebihi sisa batch asal; pecah retur per batch.',
                ]);
            }

            $batch = ProductBatch::lockForUpdate()->findOrFail($allocation->batch_id);
            $product = $detail->product;
            $unitCost = (float) $allocation->unit_cost;

            $maxRefund = round($qty * (float) $detail->unit_price, 2);
            $refundAmount = min($refundAmount ?? $maxRefund, $maxRefund);
            $paymentMethod = $detail->order?->payments?->payment_method;

            $refundMethod = $refundAmount <= 0 ? null : match ($paymentMethod) {
                'potong_gaji' => 'tagihan',
                'cash' => 'tunai',
                default => 'transfer',
            };

            $return = ReturnItem::create([
                'type' => 'anggota',
                'order_detail_id' => $detail->order_detail_id,
                'batch_id' => $batch->id,
                'product_id' => $detail->product_id,
                'qty' => $qty,
                'condition' => $layakJual ? 'layak_jual' : 'tidak_layak',
                'refund_amount' => $refundAmount,
                'refund_method' => $refundMethod,
                'reason' => $reason,
                'created_by' => auth()->id(),
                'occurred_at' => $at,
            ]);

            if ($layakJual) {
                $batch->increment('qty_remaining', $qty);
                $product->increment('quantity_in_stock', $qty);
                $this->recordMovement($product, $batch, 'retur_anggota', $qty, $unitCost, $reason, 'returns', $return->id, $at);
            } else {
                // The item never re-enters sellable stock, but the ledger still
                // records the return and the loss so reports reconcile.
                $this->recordMovement($product, $batch, 'retur_anggota', $qty, $unitCost, $reason, 'returns', $return->id, $at);
                $this->recordMovement($product, $batch, 'penghapusan', -$qty, $unitCost, $reason.' (tidak layak jual)', 'returns', $return->id, $at);
            }

            if ($refundAmount > 0) {
                if ($refundMethod === 'tagihan') {
                    $purchase = $detail->order?->payments;
                    $piutang = $purchase
                        ? Piutang::where('source_type', 'pembelian')->where('source_id', $purchase->payment_id)->first()
                        : null;

                    if (! $piutang) {
                        throw ValidationException::withMessages([
                            'qty' => 'Tagihan asal potong gaji tidak ditemukan; retur tidak dapat dikreditkan.',
                        ]);
                    }

                    $adjustment = Piutang::create([
                        'user_id' => $piutang->user_id,
                        'bagian_id' => $piutang->bagian_id,
                        'source_type' => 'penyesuaian',
                        'source_id' => 0,
                        'amount' => -$refundAmount,
                        'keterangan' => 'Retur: '.$reason,
                        'status' => 'belum_lunas',
                        'period' => $this->openPeriodFor($piutang),
                        'created_by' => auth()->id(),
                    ]);

                    $return->update(['piutang_id' => $adjustment->id]);
                } elseif ($refundMethod === 'tunai') {
                    $this->kas->catat('keluar', $refundAmount, 'retur', $return->id, $reason, $at);
                }
            }

            $this->audit->record('retur.dibuat', 'returns', $return->id, null, [
                'order_detail_id' => $detail->order_detail_id,
                'qty' => $qty,
                'condition' => $return->condition,
                'refund_amount' => $refundAmount,
                'refund_method' => $refundMethod,
            ]);

            return $return;
        });
    }

    public function returnSupplier(
        ProductBatch $batch,
        int $qty,
        string $reason,
        string $condition = 'tidak_layak',
        ?string $creditNoteRef = null,
        ?DateTimeInterface $at = null,
    ): ReturnItem {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah retur harus lebih dari nol.']);
        }

        $at = $at ? Carbon::instance($at) : now();

        return DB::transaction(function () use ($batch, $qty, $reason, $condition, $creditNoteRef, $at) {
            $batch = ProductBatch::lockForUpdate()->findOrFail($batch->id);

            if ($qty > $batch->qty_remaining) {
                throw ValidationException::withMessages(['qty' => 'Jumlah retur melebihi sisa batch.']);
            }

            $batch->decrement('qty_remaining', $qty);
            $product = $batch->product;
            $product->decrement('quantity_in_stock', $qty);
            $this->recordMovement($product, $batch, 'retur_supplier', -$qty, (float) $batch->unit_cost, $reason, 'returns', 0, $at);

            $return = ReturnItem::create([
                'type' => 'supplier',
                'batch_id' => $batch->id,
                'product_id' => $product->product_id,
                'qty' => $qty,
                'condition' => $condition,
                'credit_note_ref' => $creditNoteRef,
                'reason' => $reason,
                'created_by' => auth()->id(),
                'occurred_at' => $at,
            ]);

            $this->audit->record('retur.dibuat', 'returns', $return->id, null, [
                'type' => 'supplier',
                'batch_id' => $batch->id,
                'qty' => $qty,
                'credit_note_ref' => $creditNoteRef,
            ]);

            return $return;
        });
    }

    /**
     * Corrections must land in a period that has no settlement yet; otherwise
     * the credit could never be settled (one pelunasan per owner+period).
     */
    private function openPeriodFor(?Piutang $purchase): string
    {
        $period = Piutang::periodFor(now());
        $ownerType = $purchase && $purchase->bagian_id ? 'bagian' : 'anggota';
        $ownerId = (int) ($purchase?->user_id ?? $purchase?->bagian_id ?? 0);

        for ($i = 0; $i < 24; $i++) {
            $settled = TagihanPelunasan::where('period', $period)
                ->when($ownerType === 'anggota', fn ($q) => $q->where('user_id', $ownerId), fn ($q) => $q->where('bagian_id', $ownerId))
                ->exists();

            if (! $settled) {
                return $period;
            }

            $period = Carbon::createFromFormat('!Y-m', $period)->addMonth()->format('Y-m');
        }

        return Piutang::periodFor(now());
    }

    /**
     * Admin correction for a recorded return. Stock, refund, and tagihan
     * adjustment are reversed and the original row is kept for audit.
     */
    public function cancelReturn(ReturnItem $return, string $reason, User $admin): void
    {
        DB::transaction(function () use ($return, $reason, $admin) {
            $return = ReturnItem::lockForUpdate()->findOrFail($return->id);

            if ($return->cancelled_at) {
                throw ValidationException::withMessages(['return' => 'Retur ini sudah dibatalkan.']);
            }

            $return->loadMissing(['product', 'batch', 'orderDetail.order.payments']);

            if ($return->type === 'supplier') {
                $batch = ProductBatch::lockForUpdate()->findOrFail($return->batch_id);
                $batch->increment('qty_remaining', $return->qty);
                $batch->product->increment('quantity_in_stock', $return->qty);
                $this->recordMovement($batch->product, $batch, 'retur_supplier', $return->qty, (float) $batch->unit_cost, 'Batal retur: '.$reason, 'returns', $return->id, now());
            } elseif ($return->batch) {
                $batch = ProductBatch::lockForUpdate()->findOrFail($return->batch_id);
                $product = $batch->product;

                if ($return->condition === 'layak_jual') {
                    $batch->decrement('qty_remaining', $return->qty);
                    $product->decrement('quantity_in_stock', $return->qty);
                    $this->recordMovement($product, $batch, 'retur_anggota', -$return->qty, (float) $batch->unit_cost, 'Batal retur: '.$reason, 'returns', $return->id, now());
                } else {
                    // The original bad return was net zero; reverse both legs.
                    $this->recordMovement($product, $batch, 'retur_anggota', -$return->qty, (float) $batch->unit_cost, 'Batal retur: '.$reason, 'returns', $return->id, now());
                    $this->recordMovement($product, $batch, 'penghapusan', $return->qty, (float) $batch->unit_cost, 'Batal retur: '.$reason, 'returns', $return->id, now());
                }
            }

            if ($return->refund_amount > 0) {
                if ($return->refund_method === 'tunai') {
                    $this->kas->catat('masuk', $return->refund_amount, 'retur_batal', $return->id, $reason, now());
                } elseif ($return->refund_method === 'tagihan' && $return->orderDetail?->order) {
                    $payment = $return->orderDetail->order->payments;
                    $purchase = $payment
                        ? Piutang::where('source_type', 'pembelian')->where('source_id', $payment->payment_id)->first()
                        : null;

                    if ($purchase) {
                        Piutang::create([
                            'user_id' => $purchase->user_id,
                            'bagian_id' => $purchase->bagian_id,
                            'source_type' => 'penyesuaian',
                            'source_id' => 0,
                            'amount' => $return->refund_amount,
                            'keterangan' => 'Batal retur: '.$reason,
                            'status' => 'belum_lunas',
                            'period' => $this->openPeriodFor($purchase),
                            'created_by' => $admin->user_id,
                        ]);
                    }
                }
            }

            $return->update([
                'cancelled_at' => now(),
                'cancelled_by' => $admin->user_id,
                'cancel_reason' => $reason,
            ]);

            $this->audit->record('retur.dibatalkan', 'returns', $return->id, null, [
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Go-live snapshot: one batch per product that has stock but no batch yet.
     */
    public function openingSnapshot(User $actor): int
    {
        return DB::transaction(function () use ($actor) {
            $products = Product::where('quantity_in_stock', '>', 0)
                ->whereDoesntHave('batches')
                ->get();

            if ($products->isEmpty()) {
                return 0;
            }

            $receipt = StockReceipt::create([
                'received_at' => now(),
                'note' => 'Saldo awal persediaan (snapshot go-live)',
                'created_by' => $actor->user_id,
            ]);

            foreach ($products as $product) {
                $batch = ProductBatch::create([
                    'product_id' => $product->product_id,
                    'stock_receipt_id' => $receipt->id,
                    'expiry_date' => null,
                    'qty_received' => $product->quantity_in_stock,
                    'qty_remaining' => $product->quantity_in_stock,
                    'unit_cost' => $product->harga_beli,
                    'received_at' => now(),
                ]);

                $this->recordMovement($product, $batch, 'masuk', $product->quantity_in_stock, (float) $product->harga_beli, 'Saldo awal', 'stock_receipt', $receipt->id, now());
            }

            $this->audit->record('stok.snapshot_awal', 'stock_receipts', $receipt->id, null, [
                'produk' => $products->count(),
            ]);

            return $products->count();
        });
    }

    public function startOpname(string $period, User $actor): StockOpname
    {
        return DB::transaction(function () use ($period, $actor) {
            $existing = StockOpname::where('period', $period)->first();
            if ($existing) {
                if ($existing->status === 'draft') {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'period' => 'Periode ini sudah memiliki opname yang disetujui.',
                ]);
            }

            $opname = StockOpname::create([
                'period' => $period,
                'status' => 'draft',
                'created_by' => $actor->user_id,
            ]);

            ProductBatch::where('qty_remaining', '>', 0)
                ->orderBy('id')
                ->each(function (ProductBatch $batch) use ($opname) {
                    StockOpnameLine::create([
                        'stock_opname_id' => $opname->id,
                        'product_id' => $batch->product_id,
                        'batch_id' => $batch->id,
                        'system_qty' => $batch->qty_remaining,
                    ]);
                });

            $this->audit->record('opname.dibuat', 'stock_opnames', $opname->id, null, [
                'period' => $period,
            ]);

            return $opname;
        });
    }

    /** @param array<int|string, int|string|null> $counts line id => counted qty */
    public function saveCounts(StockOpname $opname, array $counts): void
    {
        if ($opname->status !== 'draft') {
            throw ValidationException::withMessages(['opname' => 'Opname yang sudah disetujui tidak dapat diubah.']);
        }

        DB::transaction(function () use ($opname, $counts) {
            foreach ($opname->lines as $line) {
                if (! array_key_exists($line->id, $counts)) {
                    continue;
                }

                $value = $counts[$line->id];
                $counted = $value === null || $value === '' ? null : (int) $value;

                $line->update([
                    'counted_qty' => $counted,
                    'difference' => $counted === null ? 0 : $counted - $line->system_qty,
                ]);
            }
        });
    }

    public function approveOpname(StockOpname $opname, User $admin): void
    {
        if ($opname->status !== 'draft') {
            throw ValidationException::withMessages(['opname' => 'Opname ini sudah disetujui.']);
        }

        $opname->loadMissing('lines.batch');

        if ($opname->lines->contains(fn ($line) => $line->counted_qty === null)) {
            throw ValidationException::withMessages(['opname' => 'Semua baris harus dihitung sebelum disetujui.']);
        }

        DB::transaction(function () use ($opname, $admin) {
            $opname = StockOpname::lockForUpdate()->findOrFail($opname->id);

            if ($opname->status !== 'draft') {
                throw ValidationException::withMessages(['opname' => 'Opname ini sudah disetujui.']);
            }

            foreach ($opname->lines as $line) {
                if ($line->counted_qty === null) {
                    continue;
                }

                if (! $line->batch) {
                    throw ValidationException::withMessages([
                        'opname' => 'Batch untuk baris opname tidak ditemukan; opname tidak dapat disetujui.',
                    ]);
                }

                $batch = ProductBatch::lockForUpdate()->findOrFail($line->batch_id);
                $delta = (int) $line->counted_qty - (int) $batch->qty_remaining;

                if ($delta === 0) {
                    continue;
                }

                $batch->update(['qty_remaining' => $line->counted_qty]);

                $product = $batch->product;

                if ((int) $product->quantity_in_stock + $delta < 0) {
                    throw ValidationException::withMessages([
                        'opname' => 'Selisih opname membuat stok produk negatif: '.$product->product_name,
                    ]);
                }

                $product->increment('quantity_in_stock', $delta);

                $this->recordMovement(
                    $product,
                    $batch,
                    'opname',
                    $delta,
                    (float) $batch->unit_cost,
                    'Opname '.$opname->period,
                    'stock_opnames',
                    $opname->id,
                    now(),
                );
            }

            $opname->update([
                'status' => 'approved',
                'approved_by' => $admin->user_id,
                'approved_at' => now(),
            ]);

            $this->audit->record('opname.disetujui', 'stock_opnames', $opname->id, null, [
                'period' => $opname->period,
                'baris' => $opname->lines->count(),
            ]);
        });
    }

    /**
     * Batches ordered FEFO: nearest expiry first, no-expiry last, then oldest
     * receipt. Caller owns the surrounding transaction.
     */
    private function fefoBatches(Product $product, bool $lock = false): Collection
    {
        $query = ProductBatch::where('product_id', $product->product_id)
            ->where('qty_remaining', '>', 0)
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    private function recordMovement(
        Product $product,
        ProductBatch $batch,
        string $type,
        int $qty,
        float $unitCost,
        ?string $reason = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?DateTimeInterface $occurredAt = null,
    ): StockMovement {
        return StockMovement::create([
            'product_id' => $product->product_id,
            'batch_id' => $batch->id,
            'type' => $type,
            'qty' => $qty,
            'unit_cost' => $unitCost,
            'reason' => $reason,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'occurred_at' => $occurredAt ? Carbon::instance($occurredAt) : now(),
            'created_by' => auth()->id(),
        ]);
    }
}
