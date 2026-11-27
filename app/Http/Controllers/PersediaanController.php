<?php

namespace App\Http\Controllers;

use App\Services\InventoryReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PersediaanController extends Controller
{
    public function __construct(private InventoryReportService $reports) {}

    public function harian(Request $request)
    {
        $tanggal = $this->dateOrToday($request->input('tanggal'));

        return view('contents.persediaan.harian', [
            'data' => $this->reports->harian($tanggal),
            'tanggal' => $tanggal,
        ]);
    }

    public function rekap(Request $request)
    {
        [$dari, $sampai] = $this->rangeFromRequest($request);

        return view('contents.persediaan.rekap', [
            'data' => $this->reports->rentang($dari, $sampai),
            'bulan' => $dari->copy()->startOfMonth(),
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    public function cetak(Request $request)
    {
        [$dari, $sampai] = $this->rangeFromRequest($request);

        return view('contents.persediaan.cetak', [
            'data' => $this->reports->rentang($dari, $sampai),
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    public function harianExport(Request $request)
    {
        $tanggal = $this->dateOrToday($request->input('tanggal'));
        $data = $this->reports->harian($tanggal);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Harian');
        $sheet->fromArray(['Laporan Persediaan Harian '.$tanggal->format('Y-m-d')], null, 'A1');
        $sheet->fromArray(['Metode', 'Transaksi', 'Nilai'], null, 'A3');
        $row = 4;
        foreach ($data['penjualan'] as $line) {
            $sheet->fromArray([$line->payment_method, $line->jumlah, $line->total], null, 'A'.$row);
            $sheet->getCell('A'.$row)->setValueExplicit((string) $line->payment_method, DataType::TYPE_STRING);
            $row++;
        }
        $row++;
        $sheet->fromArray([
            'Laba (HPP dibekukan)', $data['laba'],
            'Tagihan baru', $data['tagihan_baru'],
            'Pelunasan', $data['pelunasan'],
            'Penghapusan', $data['penghapusan'],
        ], null, 'A'.$row);

        $expiry = $spreadsheet->createSheet();
        $expiry->setTitle('Kedaluwarsa');
        $this->writeExpirySheet($expiry, $data['kedaluwarsa']);

        foreach ($spreadsheet->getAllSheets() as $current) {
            foreach (range('A', 'F') as $column) {
                $current->getColumnDimension($column)->setAutoSize(true);
            }
        }

        return $this->streamXlsx($spreadsheet, 'laporan-persediaan-'.$tanggal->format('Ymd').'.xlsx');
    }

    public function export(Request $request)
    {
        [$dari, $sampai] = $this->rangeFromRequest($request);
        $data = $this->reports->rentang($dari, $sampai);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ringkasan');
        $sheet->fromArray(['Rekap Persediaan '.$dari->format('Y-m-d').' s/d '.$sampai->format('Y-m-d')], null, 'A1');
        $sheet->fromArray([
            'Nilai stok awal', $data['opening_value'],
            'Masuk', $data['masuk'],
            'Keluar', $data['keluar'],
            'Retur anggota', $data['retur_value'],
            'Retur supplier', $data['supplier_value'],
            'Penyesuaian opname', $data['opname_value'],
            'Penghapusan', $data['penghapusan'],
            'Kerugian', $data['kerugian'],
            'Nilai stok akhir', $data['akhir_value'],
        ], null, 'A3');

        $products = $spreadsheet->createSheet();
        $products->setTitle('Per Produk');
        $products->fromArray([
            'Produk', 'Stok awal qty', 'Stok awal (Rp)', 'Masuk qty', 'Masuk (Rp)',
            'Keluar qty', 'Keluar (Rp)', 'Retur qty', 'Retur (Rp)', 'Retur supplier qty',
            'Opname qty', 'Penghapusan qty', 'Stok fisik', 'Stok layak jual', 'Nilai akhir (Rp)',
        ], null, 'A1');
        $row = 2;
        foreach ($data['per_product'] as $line) {
            $products->fromArray([
                $line['product']->product_name,
                $line['opening_qty'], $line['opening_value'],
                $line['masuk_qty'], $line['masuk'],
                $line['keluar_qty'], $line['keluar'],
                $line['retur_qty'], $line['retur'], $line['supplier_qty'],
                $line['opname_qty'], $line['hapus_qty'],
                $line['fisik_qty'], $line['akhir_qty'], $line['akhir_value'],
            ], null, 'A'.$row);
            $products->getCell('A'.$row)->setValueExplicit((string) $line['product']->product_name, DataType::TYPE_STRING);
            $row++;
        }
        $products->getStyle('A1:O1')->getFont()->setBold(true);

        $expiry = $spreadsheet->createSheet();
        $expiry->setTitle('Kedaluwarsa');
        $this->writeExpirySheet($expiry, $data['kedaluwarsa']);

        $returns = $spreadsheet->createSheet();
        $returns->setTitle('Retur');
        $returns->fromArray([
            'Tanggal', 'Produk', 'Qty', 'Jenis', 'Kondisi', 'Nilai', 'Dampak tagihan', 'Periode tagihan', 'Alasan',
        ], null, 'A1');
        $row = 2;
        foreach ($data['retur'] as $retur) {
            $returns->fromArray([
                $retur->occurred_at?->format('Y-m-d'),
                $retur->product?->product_name,
                $retur->qty,
                $retur->type,
                $retur->condition,
                $retur->refund_amount,
                $retur->piutang?->amount,
                $retur->piutang?->period,
                $retur->reason,
            ], null, 'A'.$row);
            $returns->getCell('B'.$row)->setValueExplicit((string) $retur->product?->product_name, DataType::TYPE_STRING);
            $returns->getCell('I'.$row)->setValueExplicit((string) $retur->reason, DataType::TYPE_STRING);
            $row++;
        }
        $returns->getStyle('A1:I1')->getFont()->setBold(true);

        $losses = $spreadsheet->createSheet();
        $losses->setTitle('Kerugian');
        $losses->fromArray(['Tanggal', 'Produk', 'Kategori', 'Qty', 'Nilai', 'Alasan'], null, 'A1');
        $row = 2;
        foreach ($data['kerugian_detail'] as $loss) {
            $losses->fromArray([
                Carbon::parse($loss['tanggal'])->format('Y-m-d'),
                $loss['product'], $loss['kategori'], $loss['qty'], $loss['nilai'], $loss['alasan'],
            ], null, 'A'.$row);
            $losses->getCell('B'.$row)->setValueExplicit((string) $loss['product'], DataType::TYPE_STRING);
            $losses->getCell('C'.$row)->setValueExplicit((string) $loss['kategori'], DataType::TYPE_STRING);
            $losses->getCell('F'.$row)->setValueExplicit((string) $loss['alasan'], DataType::TYPE_STRING);
            $row++;
        }
        $losses->getStyle('A1:F1')->getFont()->setBold(true);

        foreach ($spreadsheet->getAllSheets() as $current) {
            foreach (range('A', 'O') as $column) {
                $current->getColumnDimension($column)->setAutoSize(true);
            }
        }

        return $this->streamXlsx($spreadsheet, 'rekap-persediaan-'.$dari->format('Ymd').'-'.$sampai->format('Ymd').'.xlsx');
    }

    private function writeExpirySheet($sheet, $rows): void
    {
        $sheet->fromArray(['Produk', 'Batch', 'Kedaluwarsa', 'Sisa qty', 'Nilai', 'Hari tersisa', 'Status'], null, 'A1');
        $row = 2;
        foreach ($rows as $line) {
            $sheet->fromArray([
                $line['product']?->product_name,
                $line['batch']->id,
                $line['batch']->expiry_date?->format('Y-m-d'),
                $line['remaining'],
                $line['value'],
                $line['days_left'],
                $line['expired'] ? 'Kedaluwarsa' : 'Mendekati',
            ], null, 'A'.$row);
            $sheet->getCell('A'.$row)->setValueExplicit((string) $line['product']?->product_name, DataType::TYPE_STRING);
            $row++;
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
    }

    private function streamXlsx(Spreadsheet $spreadsheet, string $filename)
    {
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function rangeFromRequest(Request $request): array
    {
        $dari = $this->dateOrNull($request->input('dari'));
        $sampai = $this->dateOrNull($request->input('sampai'));

        if ($dari === null && $sampai === null) {
            $bulan = $this->monthOrDefault($request->input('bulan'));

            return [$bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth()];
        }

        $dari ??= $sampai->copy();
        $sampai ??= $dari->copy();

        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai];
    }

    private function dateOrNull(?string $value): ?Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
            if ($date && $date->format('Y-m-d') === $value) {
                return $date;
            }
        }

        return null;
    }

    private function monthOrDefault(?string $value): Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}$/', $value)) {
            $date = Carbon::createFromFormat('!Y-m', $value);
            if ($date && $date->format('Y-m') === $value) {
                return $date->startOfMonth();
            }
        }

        return Carbon::today()->startOfMonth();
    }

    private function dateOrToday(?string $value): Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
            if ($date && $date->format('Y-m-d') === $value) {
                return $date;
            }
        }

        return Carbon::today();
    }
}
