<?php

namespace App\Http\Controllers;

use App\Models\StockOpname;
use App\Services\StockService;
use Illuminate\Http\Request;

class StockOpnameController extends Controller
{
    public function index()
    {
        return view('contents.opname.index', [
            'opnames' => StockOpname::withCount('lines')->orderByDesc('period')->get(),
            'periodeSekarang' => now()->format('Y-m'),
        ]);
    }

    public function store(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $opname = $stock->startOpname($data['period'], $request->user());

        return redirect()->route('opname.show', $opname)->with('success', 'Draft opname dibuat.');
    }

    public function show(StockOpname $opname)
    {
        $opname->load(['lines.product', 'lines.batch']);

        return view('contents.opname.show', compact('opname'));
    }

    public function save(Request $request, StockOpname $opname, StockService $stock)
    {
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $stock->saveCounts($opname, $data['counts']);

        return redirect()->route('opname.show', $opname)->with('success', 'Hasil hitung disimpan sebagai draft.');
    }

    public function approve(Request $request, StockOpname $opname, StockService $stock)
    {
        $stock->approveOpname($opname, $request->user());

        return redirect()->route('opname.show', $opname)->with('success', 'Opname disetujui dan selisih diposting.');
    }
}
