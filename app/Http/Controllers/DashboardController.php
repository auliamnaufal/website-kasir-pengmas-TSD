<?php

namespace App\Http\Controllers;

use App\Services\LaporanService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DashboardController extends Controller
{
    public function __construct(private LaporanService $laporan) {}

    public function index(Request $request)
    {
        [$dari, $sampai] = $this->range($request);
        $kasirId = $this->kasirScope($request);

        $hariIni = $this->laporan->rentang($dari, $sampai, $kasirId);
        $panjang = $dari->diffInDays($sampai) + 1;
        $sebelumDari = $dari->copy()->subDays($panjang);
        $sebelumSampai = $dari->copy()->subDay();
        $kemarin = $this->laporan->rentang($sebelumDari, $sebelumSampai, $kasirId);

        $perKasir = $this->scopedPerKasir($hariIni['per_kasir'], $kasirId);

        return view('contents.dashboard', [
            'omsetChange' => $this->calculatePercentageChange($kemarin['omset'], $hariIni['omset']),
            'keuntunganChange' => $this->calculatePercentageChange($kemarin['keuntungan'], $hariIni['keuntungan']),
            'kasChange' => $this->calculatePercentageChange($kemarin['kas_diterima'], $hariIni['kas_diterima']),
            'transaksiChange' => $this->calculatePercentageChange($kemarin['transaksi'], $hariIni['transaksi']),
            'totalOmset' => $hariIni['omset'],
            'kasDiterima' => $hariIni['kas_diterima'],
            'jumlahTransaksi' => $hariIni['transaksi'],
            'riwayatTransaksi' => $this->laporan->riwayatTransaksi($dari, $sampai, $kasirId),
            'totalKeuntungan' => $hariIni['keuntungan'],
            'perKasir' => $perKasir,
            'produkTerlaris' => $this->laporan->produkTerlaris(null, 10, $kasirId),
            'produkHampirHabis' => $this->laporan->produkHampirHabis(),
            'omsetPerUnit' => $this->unitOmset($dari, $sampai, $kasirId, $hariIni['omset']),
            'dari' => $dari,
            'sampai' => $sampai,
            'isKasir' => $kasirId !== null,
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

        $produkTerlaris = $this->laporan->produkTerlaris($dateFilter, 10, $this->kasirScope($request));

        // Siapkan data untuk dikirim ke frontend
        return response()->json([
            'product_names' => $produkTerlaris->pluck('product_name'),
            'total_terjual' => $produkTerlaris->pluck('total_terjual'),
        ]);
    }

    public function monthlyReport(Request $request)
    {
        $now = $this->reportMonth($request);
        $kasirId = $this->kasirScope($request);
        $data = $this->laporan->bulanan($now->month, $now->year, $kasirId);
        $data['perKasir'] = $this->scopedPerKasir($data['perKasir'], $kasirId);

        return view('contents.monthly', $data + [
            'omsetPerUnit' => $this->unitOmset($now->copy()->startOfMonth(), $now->copy()->endOfMonth(), $kasirId, $data['totalOmsetBulanIni']),
            'bulan' => $now,
            'isKasir' => $kasirId !== null,
        ]);
    }

    public function exportHarian(Request $request)
    {
        [$dari, $sampai] = $this->range($request);
        $kasirId = $this->kasirScope($request);
        $ringkasan = $this->laporan->rentang($dari, $sampai, $kasirId);
        $riwayat = $this->laporan->itemPenjualan($dari, $sampai, $kasirId);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ringkasan');
        $sheet->fromArray(['Laporan Penjualan '.$dari->format('Y-m-d').' s/d '.$sampai->format('Y-m-d')], null, 'A1');
        $sheet->fromArray([
            'Penjualan (semua metode)', 'Kas diterima', 'Transaksi', 'Keuntungan',
        ], null, 'A3');
        $sheet->fromArray([
            $ringkasan['omset'],
            $ringkasan['kas_diterima'],
            $ringkasan['transaksi'],
            $ringkasan['keuntungan'],
        ], null, 'A4');
        $sheet->getStyle('A3:D3')->getFont()->setBold(true);

        $this->writeTransactionSheet($spreadsheet, $riwayat);
        $this->writePerKasirSheet($spreadsheet, $ringkasan['per_kasir']);

        foreach ($spreadsheet->getAllSheets() as $current) {
            foreach (range('A', 'K') as $column) {
                $current->getColumnDimension($column)->setAutoSize(true);
            }
        }

        return $this->xlsx($spreadsheet, 'laporan-harian-'.$dari->format('Ymd').'-'.$sampai->format('Ymd').'.xlsx');
    }

    public function exportBulanan(Request $request)
    {
        $bulan = $this->reportMonth($request);
        $kasirId = $this->kasirScope($request);
        $data = $this->laporan->bulanan($bulan->month, $bulan->year, $kasirId);
        $data['omsetPerUnit'] = $this->unitOmset($bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth(), $kasirId, $data['totalOmsetBulanIni']);
        $perKasir = $this->scopedPerKasir($data['perKasir'], $kasirId);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ringkasan');
        $sheet->fromArray(['Laporan Bulanan '.$bulan->format('Y-m').' (bulan kalender)'], null, 'A1');
        $sheet->fromArray([
            'Penjualan (semua metode)', 'Kas diterima', 'Jumlah transaksi', 'Keuntungan', 'Rata-rata penjualan harian',
        ], null, 'A3');
        $sheet->fromArray([
            $data['totalOmsetBulanIni'],
            $data['kasDiterimaBulanIni'],
            $data['jumlahTransaksiBulanIni'],
            $data['totalPendapatanBersih'],
            $data['rataRataPenjualanHarian'],
        ], null, 'A4');
        $sheet->getStyle('A3:E3')->getFont()->setBold(true);

        $unit = $spreadsheet->createSheet();
        $unit->setTitle('per unit');
        $unit->fromArray(['Unit', 'Omset'], null, 'A1');
        $row = 2;
        foreach ($data['omsetPerUnit'] as $line) {
            $unit->fromArray([$line['nama'], $line['omset']], null, 'A'.$row);
            $unit->getCell('A'.$row)->setValueExplicit((string) $line['nama'], DataType::TYPE_STRING);
            $row++;
        }

        $this->writePerKasirSheet($spreadsheet, $perKasir);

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
        $produk->fromArray(['Produk', 'Kategori', 'Terjual', 'Penjualan', 'Keuntungan'], null, 'A1');
        $row = 2;
        foreach ($data['produkReport'] as $line) {
            $produk->fromArray([$line->product_name, $line->category_name, $line->total_terjual, $line->total_omset, $line->total_keuntungan], null, 'A'.$row);
            $produk->getCell('A'.$row)->setValueExplicit((string) $line->product_name, DataType::TYPE_STRING);
            $produk->getCell('B'.$row)->setValueExplicit((string) $line->category_name, DataType::TYPE_STRING);
            $row++;
        }

        // Rincian transaksi bulan ini: pembeli/Peminta, item, Kasir, metode, nominal.
        $this->writeTransactionSheet($spreadsheet, $this->laporan->itemPenjualan(
            $bulan->copy()->startOfMonth(),
            $bulan->copy()->endOfMonth(),
            $kasirId,
        ));

        foreach ($spreadsheet->getAllSheets() as $s) {
            $s->getStyle('A1:E1')->getFont()->setBold(true);
            foreach (range('A', 'E') as $column) {
                $s->getColumnDimension($column)->setAutoSize(true);
            }
        }

        return $this->xlsx($spreadsheet, 'laporan-bulanan-'.$bulan->format('Ym').'.xlsx');
    }

    /** Kasir only sees the POS unit with their own total; Admin sees every unit. */
    private function unitOmset(Carbon $dari, Carbon $sampai, ?int $kasirId, float $posOmset): array
    {
        $units = $this->laporan->omsetPerUnit($dari, $sampai);

        if ($kasirId === null) {
            return $units;
        }

        return collect($units)
            ->map(function (array $unit) use ($posOmset) {
                if ($unit['nama'] === 'Toko (Kasir)') {
                    $unit['omset'] = $posOmset;
                }

                return $unit;
            })
            ->filter(fn (array $unit) => $unit['nama'] === 'Toko (Kasir)')
            ->values()
            ->all();
    }

    private function scopedPerKasir(Collection $perKasir, ?int $kasirId): Collection
    {
        return $kasirId === null
            ? $perKasir
            : $perKasir->where('kasir_id', $kasirId)->values();
    }

    /** Lembar rincian item: pembeli/Peminta, item, Kasir, metode, nominal. */
    private function writeTransactionSheet(Spreadsheet $spreadsheet, Collection $items): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Transaksi');
        $sheet->fromArray([
            'Waktu', 'Order', 'Pembeli', 'Peminta', 'Barang', 'Qty', 'Harga', 'Total baris',
            'Kasir', 'Metode', 'Nominal pembayaran',
        ], null, 'A1');

        $row = 2;
        foreach ($items as $trx) {
            $sheet->fromArray([
                Carbon::parse($trx->time)->format('Y-m-d H:i'),
                $trx->order_id,
                $trx->pembeli ?? 'Umum',
                $trx->peminta ?? '-',
                $trx->product_name,
                (int) $trx->quantity,
                (float) $trx->unit_price,
                (float) $trx->unit_price * (int) $trx->quantity,
                $trx->kasir ?? '-',
                $trx->payment_method,
                (float) $trx->payment_amount,
            ], null, 'A'.$row);
            foreach (['B', 'C', 'D', 'E', 'I', 'J'] as $column) {
                $sheet->getCell($column.$row)->setValueExplicit((string) $sheet->getCell($column.$row)->getValue(), DataType::TYPE_STRING);
            }
            $row++;
        }

        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
    }

    private function writePerKasirSheet(Spreadsheet $spreadsheet, Collection $perKasir): void
    {
        if ($perKasir->isEmpty()) {
            return;
        }

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Per Kasir');
        $sheet->fromArray(['Kasir', 'Transaksi', 'Total penjualan'], null, 'A1');

        $row = 2;
        foreach ($perKasir as $line) {
            $sheet->fromArray([$line['kasir'], $line['jumlah_transaksi'], $line['total']], null, 'A'.$row);
            $sheet->getCell('A'.$row)->setValueExplicit((string) $line['kasir'], DataType::TYPE_STRING);
            $row++;
        }

        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
    }

    private function range(Request $request): array
    {
        $dari = $this->parseDate($request->input('dari')) ?? Carbon::today();
        $sampai = $this->parseDate($request->input('sampai')) ?? $dari->copy();

        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai];
    }

    /** Kasir is limited to their own sales; Admin sees the whole store. */
    private function kasirScope(Request $request): ?int
    {
        return $request->user()?->role === 'kasir' ? (int) $request->user()->user_id : null;
    }

    private function parseDate(?string $value): ?Carbon
    {
        $value = (string) $value;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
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
