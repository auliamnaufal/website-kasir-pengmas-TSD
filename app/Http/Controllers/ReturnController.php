<?php

namespace App\Http\Controllers;

use App\Models\OrderDetail;
use App\Models\ProductBatch;
use App\Models\ReturnItem;
use App\Services\StockService;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    public function index()
    {
        return view('contents.retur', [
            'returns' => ReturnItem::with(['product', 'batch', 'creator'])
                ->orderByDesc('occurred_at')
                ->limit(100)
                ->get(),
            'details' => OrderDetail::with(['product', 'order'])
                ->orderByDesc('order_detail_id')
                ->limit(50)
                ->get(),
            'batches' => ProductBatch::with('product')
                ->where('qty_remaining', '>', 0)
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function storeAnggota(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'order_detail_id' => ['required', 'integer', 'exists:order_details,order_detail_id'],
            'batch_id' => ['nullable', 'integer', 'exists:product_batches,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'condition' => ['required', 'in:layak_jual,tidak_layak'],
            'reason' => ['required', 'string', 'max:255'],
            'refund_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $detail = OrderDetail::findOrFail($data['order_detail_id']);

        // Refund tidak boleh melebihi nilai baris penjualan; nilai dari client
        // hanya boleh menurunkan, bukan menaikkan.
        $maxRefund = $detail->quantity * (float) $detail->unit_price;
        $refund = isset($data['refund_amount']) ? (float) $data['refund_amount'] : null;
        if ($refund !== null) {
            $refund = min($refund, $maxRefund);
        }

        $stock->returnAnggota(
            $detail,
            (int) $data['qty'],
            $data['condition'] === 'layak_jual',
            $data['reason'],
            isset($data['batch_id']) ? (int) $data['batch_id'] : null,
            $refund,
        );

        return redirect()->route('retur.index')->with('success', 'Retur anggota dicatat.');
    }

    public function storeSupplier(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:product_batches,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'condition' => ['required', 'in:layak_jual,tidak_layak'],
            'credit_note_ref' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $stock->returnSupplier(
            ProductBatch::findOrFail($data['batch_id']),
            (int) $data['qty'],
            $data['reason'],
            $data['condition'],
            $data['credit_note_ref'] ?? null,
        );

        return redirect()->route('retur.index')->with('success', 'Retur supplier dicatat.');
    }

    public function cancel(ReturnItem $return, Request $request, StockService $stock)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $stock->cancelReturn($return, $data['reason'], $request->user());

        return redirect()->route('retur.index')->with('success', 'Retur dibatalkan.');
    }
}
