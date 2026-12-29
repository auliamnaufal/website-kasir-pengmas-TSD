<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Piutang;
use App\Services\TagihanService;
use Illuminate\Http\Request;

/** Read-only view of the signed-in Anggota's own tagihan; never accepts an owner id. */
class TagihanSayaController extends Controller
{
    public function __construct(private TagihanService $tagihan) {}

    public function index(Request $request)
    {
        return view('contents.tagihan.saya', [
            'groups' => $this->tagihan->grouped(null, 'anggota', $request->user()->user_id),
            'periodeSekarang' => Piutang::periodFor(now()),
        ]);
    }

    public function show(Request $request, string $period)
    {
        $rows = $this->tagihan->ownerQuery('anggota', $request->user()->user_id)
            ->tagihan()
            ->where('period', $period)
            ->orderBy('id')
            ->get();

        abort_if($rows->isEmpty(), 404);

        $payments = Payment::with(['order.orderDetails.product'])
            ->whereIn('payment_id', $rows->where('source_type', 'pembelian')->pluck('source_id'))
            ->get()
            ->keyBy('payment_id');

        return view('contents.tagihan.saya-detail', [
            'period' => $period,
            'total' => round((float) $rows->sum('amount'), 2),
            'status' => $rows->every(fn (Piutang $row) => $row->status === 'lunas') ? 'lunas' : 'belum_lunas',
            'rows' => $rows->map(fn (Piutang $row) => [
                'piutang' => $row,
                'items' => $row->source_type === 'pembelian'
                    ? ($payments->get($row->source_id)?->order?->orderDetails ?? collect())
                    : collect(),
            ]),
        ]);
    }
}
