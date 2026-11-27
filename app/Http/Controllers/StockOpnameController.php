<?php

namespace App\Http\Controllers;

use App\Models\StockOpname;
use App\Services\StockService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StockOpnameController extends Controller
{
    public function index()
    {
        return view('contents.opname.index', [
            'opnames' => StockOpname::with('creator')->withCount('lines')->orderByDesc('period')->get(),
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
        $opname->load(['lines.product', 'lines.batch', 'creator', 'approvedBy']);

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

    public function export(StockOpname $opname)
    {
        abort_unless($opname->status === 'approved', 403, 'Hanya opname yang sudah disetujui dapat diekspor.');
        $opname->load(['lines.product', 'lines.batch']);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Opname');
        $sheet->fromArray(['Hasil Opname '.$opname->period.' ('.$opname->status.')'], null, 'A1');
        $sheet->fromArray(['Produk', 'Batch', 'Stok sistem', 'Hasil hitung', 'Selisih'], null, 'A3');
        $row = 4;
        foreach ($opname->lines as $line) {
            $sheet->fromArray([
                $line->product?->product_name,
                $line->batch_id ? '#'.$line->batch_id : '-',
                (int) $line->system_qty,
                $line->counted_qty,
                (int) $line->difference,
            ], null, 'A'.$row);
            $sheet->getCell('A'.$row)->setValueExplicit((string) $line->product?->product_name, DataType::TYPE_STRING);
            $row++;
        }
        $sheet->getStyle('A3:E3')->getFont()->setBold(true);
        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'opname-'.$opname->period.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function cetak(StockOpname $opname)
    {
        abort_unless($opname->status === 'approved', 403, 'Hanya opname yang sudah disetujui dapat dicetak.');
        $opname->load(['lines.product', 'lines.batch', 'creator', 'approvedBy']);

        return view('contents.opname.cetak', compact('opname'));
    }
}
