<?php

namespace App\Http\Controllers;

use App\Services\LaporanService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DashboardController extends Controller
{
    public function __construct(private LaporanService $laporan) {}

    public function index()
    {
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $hariIni = $this->laporan->harian($today);
        $kemarin = $this->laporan->harian($yesterday);

        return view('contents.dashboard', [
            'omsetChange' => $this->calculatePercentageChange($kemarin['omset'], $hariIni['omset']),
            'keuntunganChange' => $this->calculatePercentageChange($kemarin['keuntungan'], $hariIni['keuntungan']),
            'transaksiChange' => $this->calculatePercentageChange($kemarin['transaksi'], $hariIni['transaksi']),
            'totalOmset' => $hariIni['omset'],
            'jumlahTransaksi' => $hariIni['transaksi'],
            'riwayatTransaksi' => $this->laporan->riwayatTransaksi($today),
            'totalKeuntungan' => $hariIni['keuntungan'],
            'produkTerlaris' => $this->laporan->produkTerlaris(),
            'produkHampirHabis' => $this->laporan->produkHampirHabis(),
            'omsetPerUnit' => $this->laporan->omsetPerUnit($today, $today),
        ]);
    }

    private function calculatePercentageChange($previous, $current)
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0; // 100% jika sebelumnya 0 dan sekarang ada nilai
        }

        return round((($current - $previous) / $previous) * 100, 2);
    }

    public function getProdukTerlaris(Request $request)
    {
        $produkFilter = $request->input('produk_filter', 'all');

        // Menentukan tanggal berdasarkan filter
        $dateFilter = null;
        if ($produkFilter === '7_days') {
            $dateFilter = Carbon::now()->subDays(7);
        } elseif ($produkFilter === '30_days') {
            $dateFilter = Carbon::now()->subDays(30);
        }

        $produkTerlaris = $this->laporan->produkTerlaris($dateFilter);

        // Siapkan data untuk dikirim ke frontend
        return response()->json([
            'product_names' => $produkTerlaris->pluck('product_name'),
            'total_terjual' => $produkTerlaris->pluck('total_terjual'),
        ]);
    }

    public function monthlyReport(Request $request)
    {
        $now = $this->reportMonth($request);

        return view('contents.monthly', $this->laporan->bulanan($now->month, $now->year) + [
            'omsetPerUnit' => $this->laporan->omsetPerUnit($now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
            'bulan' => $now,
        ]);
    }

    public function exportHarian(Request $request)
    {
        $value = $request->input('tanggal');
        $tanggal = Carbon::today();

        if ($value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);
            if ($parsed && $parsed->format('Y-m-d') === $value) {
                $tanggal = $parsed;
            }
        }
        $harian = $this->laporan->harian($tanggal);
        $riwayat = $this->laporan->riwayatTransaksi($tanggal);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Harian');
        $sheet->fromArray(['Laporan Harian '.$tanggal->format('Y-m-d')], null, 'A1');
        $sheet->fromArray(['Omset', 'Transaksi', 'Keuntungan'], null, 'A3');
        $sheet->fromArray([$harian['omset'], $harian['transaksi'], $harian['keuntungan']], null, 'A4');

        $detail = $spreadsheet->createSheet();
        $detail->setTitle('Transaksi');
        $detail->fromArray(['Waktu', 'Order', 'Metode', 'Nominal'], null, 'A1');
        $row = 2;
        foreach ($riwayat as $trx) {
            $detail->fromArray([$trx->time, $trx->order_id, $trx->payment_method, $trx->payment_amount], null, 'A'.$row);
            $detail->getCell('C'.$row)->setValueExplicit((string) $trx->payment_method, DataType::TYPE_STRING);
            $row++;
        }
        $detail->getStyle('A1:D1')->getFont()->setBold(true);

        return $this->xlsx($spreadsheet, 'laporan-harian-'.$tanggal->format('Ymd').'.xlsx');
    }

    public function exportBulanan(Request $request)
    {
        $bulan = $this->reportMonth($request);
        $data = $this->laporan->bulanan($bulan->month, $bulan->year) + [
            'omsetPerUnit' => $this->laporan->omsetPerUnit($bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth()),
        ];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ringkasan');
        $sheet->fromArray(['Laporan Bulanan '.$bulan->format('Y-m')], null, 'A1');
        $sheet->fromArray([
            'Total omset', 'Jumlah transaksi', 'Pendapatan bersih', 'Rata-rata omset harian',
        ], null, 'A3');
        $sheet->fromArray([
            $data['totalOmsetBulanIni'],
            $data['jumlahTransaksiBulanIni'],
            $data['totalPendapatanBersih'],
            $data['rataRataPenjualanHarian'],
        ], null, 'A4');

        $unit = $spreadsheet->createSheet();
        $unit->setTitle('per unit');
        $unit->fromArray(['Unit', 'Omset'], null, 'A1');
        $row = 2;
        foreach ($data['omsetPerUnit'] as $line) {
            $unit->fromArray([$line['nama'], $line['omset']], null, 'A'.$row);
            $unit->getCell('A'.$row)->setValueExplicit((string) $line['nama'], DataType::TYPE_STRING);
            $row++;
        }

        $metode = $spreadsheet->createSheet();
        $metode->setTitle('metode bayar');
        $metode->fromArray(['Metode', 'Jumlah', 'Nominal', 'Persentase'], null, 'A1');
        $row = 2;
        foreach ($data['persentaseMetodePembayaran'] as $line) {
            $metode->fromArray([$line->payment_method, $line->jumlah, $line->total_nominal, $line->persentase], null, 'A'.$row);
            $metode->getCell('A'.$row)->setValueExplicit((string) $line->payment_method, DataType::TYPE_STRING);
            $row++;
        }

        $produk = $spreadsheet->createSheet();
        $produk->setTitle('per produk');
        $produk->fromArray(['Produk', 'Kategori', 'Terjual', 'Omset', 'Keuntungan'], null, 'A1');
        $row = 2;
        foreach ($data['produkReport'] as $line) {
            $produk->fromArray([$line->product_name, $line->category_name, $line->total_terjual, $line->total_omset, $line->total_keuntungan], null, 'A'.$row);
            $produk->getCell('A'.$row)->setValueExplicit((string) $line->product_name, DataType::TYPE_STRING);
            $produk->getCell('B'.$row)->setValueExplicit((string) $line->category_name, DataType::TYPE_STRING);
            $row++;
        }

        foreach ($spreadsheet->getAllSheets() as $s) {
            $s->getStyle('A1:E1')->getFont()->setBold(true);
            foreach (range('A', 'E') as $column) {
                $s->getColumnDimension($column)->setAutoSize(true);
            }
        }

        return $this->xlsx($spreadsheet, 'laporan-bulanan-'.$bulan->format('Ym').'.xlsx');
    }

    private function reportMonth(Request $request): Carbon
    {
        $value = (string) $request->input('bulan', now()->format('Y-m'));

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            $date = Carbon::createFromFormat('!Y-m', $value);
            if ($date && $date->format('Y-m') === $value) {
                return $date->startOfMonth();
            }
        }

        return Carbon::today()->startOfMonth();
    }

    private function xlsx(Spreadsheet $spreadsheet, string $filename)
    {
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
