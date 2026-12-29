<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Models\MataAnggaran;
use App\Models\User;
use App\Services\LaporanTemplateService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LaporanController extends Controller
{
    public const REPORTS = [
        'tagihan-sp' => ['Simpan Pinjam', 'Daftar Tagihan Simpan Pinjam'],
        'rekap-pinjaman-tahunan' => ['Simpan Pinjam', 'Rekap Pinjaman Tahunan'],
        'rekap-pinjaman' => ['Simpan Pinjam', 'Rekap Daftar Pinjaman'],
        'rincian-pinjaman' => ['Simpan Pinjam', 'Rincian Daftar Pinjaman'],
        'rincian-pelunasan' => ['Simpan Pinjam', 'Rincian Daftar Pelunasan'],
        'rekonsiliasi' => ['Simpan Pinjam', 'Rekonsiliasi Penagihan'],
        'kas-sp' => ['Simpan Pinjam', 'Kas Masuk–Kas Keluar'],
        'mutasi-kas' => ['Simpan Pinjam', 'Mutasi Kas'],
        'stock-kategori' => ['Pertokoan', 'Stock Barang Akhir Bulan'],
        'pembelian-batch' => ['Pertokoan', 'Detail Pembelian per Batch'],
        'laba-pertokoan' => ['Pertokoan', 'Laba Pertokoan'],
        'opname' => ['Pertokoan', 'Rekap Stok Opname'],
        'tagihan-kantor' => ['Perkantoran', 'Tagihan Perkantoran'],
        'rekap-kantor' => ['Perkantoran', 'Rekap Bulanan Perkantoran'],
        'mata-anggaran' => ['Perkantoran', 'Rekap Mata Anggaran'],
        'tagihan-karyawan-global' => ['Tagihan Karyawan', 'Rekap Global Harian'],
        'tagihan-karyawan' => ['Tagihan Karyawan', 'Tagihan per Anggota'],
    ];

    public const KASIR_REPORTS = ['tagihan-kantor', 'rekap-kantor', 'mata-anggaran', 'tagihan-karyawan-global', 'tagihan-karyawan'];

    public function __construct(private LaporanTemplateService $reports) {}

    public function index()
    {
        $reports = auth()->user()?->role === 'admin'
            ? self::REPORTS
            : array_intersect_key(self::REPORTS, array_flip(self::KASIR_REPORTS));

        return view('contents.laporan.index', ['reports' => $reports]);
    }


    public function cetakTagihanPerorangan(Request $request)
    {
        if (auth()->user()?->role !== 'admin' && auth()->user()?->role !== 'kasir') {
            abort(403);
        }

        $bulan = $this->bulan($request)->format('Y-m');
        $rows = User::aktif()->orderBy('name')->get()
            ->map(fn (User $user) => $this->reports->tagihanKaryawan($bulan, $user->user_id))
            ->filter(fn (array $data) => $data['rows']->isNotEmpty() || $data['opening'] != 0)
            ->values();

        return view('contents.laporan.cetak-tagihan-perorangan', ['rows' => $rows, 'bulan' => $this->bulan($request)]);
    }

    public function show(Request $request, string $report)
    {
        $this->authorizeReport($report);
        abort_unless(isset(self::REPORTS[$report]), 404);

        $data = $this->data($request, $report);

        return view('contents.laporan.show', [
            'report' => $report,
            'meta' => self::REPORTS[$report],
            'data' => $data,
            'bulan' => $this->bulan($request),
            'tahun' => (int) $request->input('tahun', now()->year),
            'bagianOptions' => Bagian::where('is_active', true)->orderBy('nama')->get(),
            'userOptions' => User::aktif()->orderBy('name')->get(),
        ]);
    }

    public function export(Request $request, string $report)
    {
        $this->authorizeReport($report);
        abort_unless(isset(self::REPORTS[$report]), 404);

        $data = $this->data($request, $report);

        if ($report === 'stock-kategori') {
            return $this->exportStockWorkbook($data, $this->bulan($request));
        }

        $rows = $this->exportRows($report, $data);
        $sheetName = substr(preg_replace('/[^A-Za-z0-9 ]/', '', self::REPORTS[$report][1]), 0, 31);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetName ?: 'Laporan');
        $sheet->fromArray($rows, null, 'A1');
        foreach (range('A', $sheet->getHighestColumn()) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = $report.'-'.($request->input('bulan', $request->input('tahun', now()->format('Y-m')))).'.xlsx';

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function data(Request $request, string $report): array
    {
        $bulan = $this->bulan($request)->format('Y-m');
        $tahun = (int) $request->input('tahun', now()->year);
        $bagianId = (int) $request->input('bagian_id', Bagian::where('is_active', true)->whereNotNull('induk_id')->value('id') ?? Bagian::where('is_active', true)->value('id'));
        $userId = (int) $request->input('user_id', User::aktif()->where('role', 'anggota')->orderBy('user_id')->value('user_id') ?? User::aktif()->value('user_id'));

        return match ($report) {
            'tagihan-sp' => $this->reports->tagihanSimpanPinjam($bulan),
            'rekap-pinjaman-tahunan' => $this->reports->rekapPinjamanTahunan($tahun),
            'rekap-pinjaman' => $this->reports->rekapDaftarPinjaman($tahun),
            'rincian-pinjaman' => ['blok' => $this->reports->rincianPinjaman($tahun), 'tahun' => $tahun],
            'rincian-pelunasan' => ['blok' => $this->reports->rincianPelunasan($tahun), 'tahun' => $tahun],
            'rekonsiliasi' => $this->reports->rekonsiliasiPenagihan($bulan),
            'kas-sp' => $this->reports->kasMasukKeluar($tahun),
            'mutasi-kas' => $this->reports->mutasiKas($tahun),
            'stock-kategori' => $this->reports->stockKategori($bulan),
            'pembelian-batch' => $this->reports->pembelianBatch($bulan),
            'laba-pertokoan' => $this->reports->labaPertokoan($bulan),
            'opname' => $this->reports->rekapOpname($bulan),
            'tagihan-kantor' => $this->reports->tagihanKantor($bulan, $bagianId),
            'rekap-kantor' => $this->reports->rekapKantor($bulan),
            'mata-anggaran' => $this->reports->rekapMataAnggaran($bulan),
            'tagihan-karyawan-global' => $this->reports->rekapTagihanKaryawan($bulan),
            'tagihan-karyawan' => $this->reports->tagihanKaryawan($bulan, $userId),
            default => [],
        };
    }

    private function exportRows(string $report, array $data): array
    {
        return match ($report) {
            'tagihan-sp' => array_merge([['No', 'Anggota', 'Pinjaman Baru', 'Pokok', 'Sisa Bulan Ini', 'Sisa Bulan Lalu', 'Simpanan Pokok', 'Simpanan Wajib', 'Bunga', 'Angsuran', 'Jumlah', 'Angsuran Ke', 'Lama', 'Sisa', 'Metode', 'Kelompok']],
                $data['rows']->values()->map(fn ($r, $i) => [$i + 1, $r['anggota']?->name, $r['baru'] ? 'Ya' : 'Tidak', $r['pokok'], $r['sisa_bulan_ini'], $r['sisa_bulan_lalu'], $r['simpanan_pokok'], $r['simpanan_wajib'], $r['bunga'], $r['angsuran'], $r['jumlah'], $r['angsuran_ke'], $r['lama'], $r['sisa_tenor'], $r['metode'], $r['kelompok']])->all()),
            'rekap-pinjaman-tahunan' => array_merge([['No', 'Anggota', 'Kelompok', 'Jumlah']], $data['rows']->values()->map(fn ($r, $i) => [$i + 1, $r['anggota']?->name, $r['kelompok'], $r['jumlah']])->all()),
            'rekap-pinjaman' => array_merge([['Bulan', 'Peminjam', 'Pinjaman', 'Administrasi', 'Sukarela']], collect($data['rows'])->map(fn ($r) => [$r['bulan']->format('F'), $r['peminjam'], $r['pinjaman'], $r['administrasi'], $r['sukarela']])->all()),
            'rincian-pinjaman', 'rincian-pelunasan' => $this->exportLoanBlocks($report, $data),
            'rekonsiliasi' => array_merge([['Anggota', 'Tagihan', 'Pembayaran', 'Sisa', 'Metode']], $data['rows']->map(fn ($r) => [$r['anggota']?->name, $r['tagihan'], $r['pembayaran'], $r['sisa'], $r['metode']])->all()),
            'kas-sp' => $this->exportKas($data),
            'mutasi-kas' => array_merge([['Bulan', 'Penerimaan', 'Pengeluaran', 'Saldo']], collect($data['rows'])->map(fn ($r) => [$r['bulan']->format('F'), $r['masuk'], $r['keluar'], $r['saldo']])->all()),
            'stock-kategori' => $this->exportStock($data),
            'pembelian-batch' => array_merge(
                [['Tanggal Terima', 'Produk', 'Kategori', 'Batch', 'Supplier', 'Kedaluwarsa', 'Qty Beli', 'Sisa Qty', 'Harga Kulak', 'Total Pembelian', 'Catatan']],
                $data['rows']->map(fn ($r) => [
                    $r['tanggal']?->format('Y-m-d'),
                    $r['produk'],
                    $r['kategori'],
                    '#'.$r['batch_id'],
                    $r['supplier'],
                    $r['kedaluwarsa']?->format('Y-m-d') ?? '-',
                    $r['qty_beli'],
                    $r['qty_sisa'],
                    $r['harga_kulak'],
                    $r['total'],
                    $r['catatan'],
                ])->all(),
                [['TOTAL', '', '', '', '', '', $data['total_qty'], '', '', $data['total_nilai'], '']]
            ),
            'laba-pertokoan' => array_merge([['Kategori', 'Saldo Awal', 'Pembelian', 'Jumlah Stock', 'HPP', 'Stock Akhir', 'Penjualan', 'Laba']], collect($data['rows'])->map(fn ($r) => [$r['kategori'], $r['opening'], $r['buy'], $r['available'], $r['hpp'], $r['closing'], $r['sales'], $r['laba']])->all()),
            'opname' => array_merge([['Barang', 'Harga Beli', 'Harga Jual', 'Sisa Stok']], $data['rows']->map(fn ($r) => [$r['product']?->product_name, $r['harga_beli'], $r['harga_jual'], $r['qty']])->all()),
            'tagihan-kantor' => $this->exportKantor($data),
            'rekap-kantor' => array_merge([['Bagian', 'Fotocopy', 'Konsumsi', 'ATK', 'Total']], $data['rows']->map(fn ($r) => [$r['bagian']->nama, $r['fotocopy'], $r['konsumsi'], $r['atk'], $r['total']])->all()),
            'mata-anggaran' => array_merge([['Bagian', ...$data['anggaran']->pluck('kode')->all(), 'Total', 'Kroscek']], $data['rows']->map(fn ($r) => [$r['bagian']->nama, ...array_values($r['values']), $r['total'], $r['kroscek']])->all()),
            'tagihan-karyawan-global' => array_merge([['Anggota', 'Total', 'Hari']], $data['rows']->map(fn ($r) => [$r['user']?->name, $r['total'], count($r['days'])])->all()),
            'tagihan-karyawan' => array_merge([['Tanggal', 'Barang', 'Jenis', 'Jumlah', 'Pembayaran', 'Sisa']], $data['rows']->map(fn ($r) => [$r['tanggal']?->format('Y-m-d'), $r['barang'], $r['jenis'], $r['jumlah'], $r['pembayaran'], $r['sisa']])->all()),
            default => [],
        };
    }



    private function exportStockWorkbook(array $data, Carbon $bulan)
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);
        $number = 1;
        foreach ($data['categories'] as $category => $lines) {
            $sheet = $spreadsheet->createSheet();
            $title = preg_replace('/[^A-Za-z0-9 ]/', '', $category) ?: 'Kategori';
            $sheet->setTitle(substr($title.' '.$number++, 0, 31));
            $sheet->fromArray(['STOCK BARANG AKHIR BULAN '.strtoupper($bulan->format('F Y')), $category], null, 'A1');
            $sheet->fromArray(['Barang', 'Sisa Qty', 'Sisa Harga', 'Sisa Nilai', 'Beli Qty', 'Beli Harga', 'Beli Nilai', 'Jual Qty', 'Jual Harga', 'Jual Nilai', 'Akhir Qty', 'Akhir Harga', 'Akhir Nilai', 'Retur Supplier', 'Hapus', 'Opname'], null, 'A3');
            $row = 4;
            foreach ($lines as $r) {
                $sheet->fromArray([
                    $r['product']->product_name, $r['opening_qty'], $r['opening_qty'] ? $r['opening_value'] / $r['opening_qty'] : 0, $r['opening_value'],
                    $r['buy_qty'], $r['buy_price'], $r['buy_value'], $r['sale_qty'], $r['sale_price'], $r['sale_value'],
                    $r['closing_qty'], $r['closing_price'], $r['closing_value'], $r['retur_supplier_value'], $r['hapus_value'], $r['opname_value'],
                ], null, 'A'.$row++);
            }
        }

        $laba = $this->reports->labaPertokoan($bulan->format('Y-m'));
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('LABA');
        $sheet->fromArray(['LABA PERTOKOAN '.strtoupper($bulan->format('F Y'))], null, 'A1');
        $sheet->fromArray(['Kategori', 'Saldo Awal', 'Pembelian', 'Jumlah Stock', 'HPP', 'Stock Akhir', 'Penjualan', 'Laba'], null, 'A3');
        $row = 4;
        foreach ($laba['rows'] as $r) {
            $sheet->fromArray([$r['kategori'], $r['opening'], $r['buy'], $r['available'], $r['hpp'], $r['closing'], $r['sales'], $r['laba']], null, 'A'.$row++);
        }
        $sheet->fromArray(['TOTAL', $laba['total']['opening'], $laba['total']['buy'], $laba['total']['available'], $laba['total']['hpp'], $laba['total']['closing'], $laba['total']['sales'], $laba['total']['laba']], null, 'A'.$row);

        $writer = new Xlsx($spreadsheet);
        $filename = 'stock-kategori-'.$bulan->format('Y-m').'.xlsx';

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function exportKas(array $data): array
    {
        $rows = [['KAS MASUK'], ['Bulan', ...array_values(LaporanTemplateService::KAS_MASUK), 'Jumlah']];
        foreach ($data['masuk'] as $m => $r) {
            $rows[] = [Carbon::create($data['tahun'], $m, 1)->format('F'), ...array_values($r), array_sum($r)];
        }
        $rows[] = ['Nilai untuk Pajak'];
        foreach ($data['pajak_bulan'] as $m => $v) {
            $rows[] = [Carbon::create($data['tahun'], $m, 1)->format('F'), $v];
        }
        $rows[] = [];
        $rows[] = ['KAS KELUAR'];
        $rows[] = ['Bulan', ...array_values(LaporanTemplateService::KAS_KELUAR), 'Jumlah'];
        foreach ($data['keluar'] as $m => $r) {
            $rows[] = [Carbon::create($data['tahun'], $m, 1)->format('F'), ...array_values($r), array_sum($r)];
        }

        return $rows;
    }

    private function exportLoanBlocks(string $report, array $data): array
    {
        $rows = [[$report === 'rincian-pinjaman' ? 'Rincian Pinjaman' : 'Rincian Pelunasan', (string) $data['tahun']]];
        foreach ($data['blok'] as $blok) {
            $rows[] = [$blok['bulan']->format('F'), 'No', 'Nama', $report === 'rincian-pinjaman' ? 'Pinjaman' : 'Pokok', 'Bunga', 'Total'];
            foreach ($blok['rows'] as $i => $r) {
                $pinjaman = $r instanceof \App\Models\Pinjaman ? $r : $r['pinjaman'];
                $rows[] = [
                    '', $i + 1, $pinjaman?->user?->name,
                    $report === 'rincian-pinjaman' ? $pinjaman?->pokok : $r['pokok'],
                    $report === 'rincian-pinjaman' ? '' : $r['bunga'],
                    $report === 'rincian-pinjaman' ? '' : $r['total'],
                ];
            }
        }

        return $rows;
    }

    private function exportStock(array $data): array
    {
        $rows = [['Kategori', 'Barang', 'Sisa Qty', 'Sisa Harga', 'Sisa Nilai', 'Beli Qty', 'Beli Harga', 'Beli Nilai', 'Jual Qty', 'Jual Harga', 'Jual Nilai', 'Akhir Qty', 'Akhir Harga', 'Akhir Nilai']];
        foreach ($data['categories'] as $category => $lines) {
            foreach ($lines as $r) {
                $rows[] = [$category, $r['product']->product_name, $r['opening_qty'], $r['opening_value'] / max(1, $r['opening_qty']), $r['opening_value'], $r['buy_qty'], $r['buy_price'], $r['buy_value'], $r['sale_qty'], $r['sale_price'], $r['sale_value'], $r['closing_qty'], $r['closing_price'], $r['closing_value']];
            }
        }

        return $rows;
    }

    private function exportKantor(array $data): array
    {
        $rows = [['Bagian', $data['bagian']->nama], ['Periode', $data['bulan']->format('F Y')], []];
        foreach (['fotocopy' => 'Fotocopy', 'konsumsi' => 'Barang Konsumsi', 'atk' => 'ATK/Materai/Prangko'] as $key => $label) {
            $rows[] = [$label, 'Tanggal', 'Peminta', 'Barang', 'Qty', 'Harga', 'Total', 'Kode'];
            foreach ($data['sections'][$key] as $r) {
                $rows[] = [$label, $r['tanggal']?->format('d-m-Y'), $r['peminta'], $r['barang'], $r['qty'], $r['harga'], $r['total'], $r['kode']];
            }
        }

        return $rows;
    }

    private function bulan(Request $request): Carbon
    {
        $value = $request->input('bulan', now()->format('Y-m'));

        return preg_match('/^\d{4}-\d{2}$/', (string) $value)
            ? Carbon::createFromFormat('!Y-m', $value)->startOfMonth()
            : now()->startOfMonth();
    }

    private function authorizeReport(string $report): void
    {
        if (auth()->user()?->role === 'admin') {
            return;
        }

        abort_unless(in_array($report, self::KASIR_REPORTS, true), 403);
    }
}
