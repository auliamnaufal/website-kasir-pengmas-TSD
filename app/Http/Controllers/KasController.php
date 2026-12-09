<?php

namespace App\Http\Controllers;

use App\Models\KasFisik;
use App\Models\KasSaldoAwal;
use App\Models\KasTransaksi;
use App\Services\AuditLogger;
use App\Services\KasService;
use App\Services\LaporanTemplateService;
use App\Services\SimpananService;
use App\Services\PinjamanService;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;

class KasController extends Controller
{
    public function index()
    {
        return view('contents.kas', [
            'entries' => KasTransaksi::where('unit', 'simpan_pinjam')->latest('occurred_at')->limit(100)->get(),
            'kategori' => LaporanTemplateService::KAS_KELUAR,
            'saldo' => KasSaldoAwal::where('unit', 'simpan_pinjam')->orderByDesc('tahun')->get(),
            'fisik' => KasFisik::latest('tanggal')->limit(30)->get(),
            'users' => User::aktif()->orderBy('name')->get(),
        ]);
    }


    public function importSaldoPinjaman(Request $request, PinjamanService $pinjaman, AuditLogger $audit)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:4096']]);

        $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $index = array_flip($header);

        foreach (['nomor_anggota', 'pokok', 'tenor'] as $required) {
            if (! isset($index[$required])) {
                return back()->withErrors(['file' => "Kolom {$required} tidak ditemukan."]);
            }
        }

        $data = [];
        foreach ($rows as $row) {
            if (trim((string) ($row[$index['nomor_anggota']] ?? '')) === '') {
                continue;
            }
            $data[] = [
                'nomor_anggota' => $row[$index['nomor_anggota']] ?? null,
                'pokok' => $row[$index['pokok']] ?? 0,
                'tenor' => $row[$index['tenor']] ?? 0,
                'bunga_persen' => $index['bunga_persen'] ?? null ? ($row[$index['bunga_persen']] ?? null) : null,
                'angsuran_ke' => $index['angsuran_ke'] ?? null ? ($row[$index['angsuran_ke']] ?? 1) : 1,
                'tanggal_mulai' => $index['tanggal_mulai'] ?? null ? ($row[$index['tanggal_mulai']] ?? null) : null,
                'metode_bayar' => $index['metode_bayar'] ?? null ? ($row[$index['metode_bayar']] ?? 'potong_gaji') : 'potong_gaji',
            ];
        }

        $result = $pinjaman->importSaldoAwal($data, $request->user());
        $audit->record('pinjaman.impor_saldo_awal', 'pinjaman', null, null, $result);

        return back()->with('success', $result['created'].' saldo awal pinjaman diimpor; '.$result['skipped'].' dilewati.')
            ->withErrors(['file' => implode(' ', $result['errors'])]);
    }

    public function storePengeluaran(Request $request, KasService $kas, AuditLogger $audit, SimpananService $simpanan)
    {
        $data = $request->validate([
            'kategori' => ['required', Rule::in(array_keys(LaporanTemplateService::KAS_KELUAR))],
            'amount' => ['required', 'numeric', 'min:1'],
            'occurred_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'exists:users,user_id'],
            'jenis_simpanan' => ['nullable', 'in:wajib,sukarela'],
        ]);

        if ($data['kategori'] === 'pengembalian_simpanan' && ! empty($data['user_id'])) {
            $simpanan->tarik(
                User::findOrFail($data['user_id']),
                $data['jenis_simpanan'] ?? 'sukarela',
                (float) $data['amount'],
                Carbon::parse($data['occurred_at']),
                $request->user(),
                $data['note'] ?? null,
            );

            return back()->with('success', 'Pengembalian simpanan dicatat dan saldo dikurangi.');
        }

        $entry = $kas->catat('keluar', (float) $data['amount'], 'manual', null, $data['note'] ?? null, Carbon::parse($data['occurred_at']), 'simpan_pinjam', $data['kategori']);
        if ($data['kategori'] === 'transfer_pertokoan') {
            $kas->catat('masuk', (float) $data['amount'], 'transfer_pertokoan', $entry->id, $data['note'] ?? 'Transfer dari Simpan Pinjam', Carbon::parse($data['occurred_at']), 'pertokoan', 'transfer_masuk');
        }
        $audit->record('kas.keluar', 'kas_transaksi', $entry->id, null, $data);

        return back()->with('success', 'Kas keluar Simpan Pinjam dicatat.');
    }

    public function storePenerimaan(Request $request, KasService $kas, AuditLogger $audit)
    {
        $data = $request->validate([
            'kategori' => ['required', Rule::in(array_keys(LaporanTemplateService::KAS_MASUK))],
            'amount' => ['required', 'numeric', 'min:1'],
            'occurred_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = $kas->catat('masuk', (float) $data['amount'], 'manual', null, $data['note'] ?? null, Carbon::parse($data['occurred_at']), 'simpan_pinjam', $data['kategori']);
        $audit->record('kas.masuk', 'kas_transaksi', $entry->id, null, $data);

        return back()->with('success', 'Penerimaan lain-lain dicatat.');
    }


    public function importHistorik(Request $request, KasService $kas, AuditLogger $audit)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:4096']]);

        $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $index = array_flip($header);

        foreach (['bulan', 'kategori', 'arah', 'jumlah'] as $required) {
            if (! isset($index[$required])) {
                return back()->withErrors(['file' => "Kolom {$required} tidak ditemukan."]);
            }
        }

        $count = 0;
        foreach ($rows as $row) {
            $bulan = trim((string) ($row[$index['bulan']] ?? ''));
            $kategori = trim((string) ($row[$index['kategori']] ?? ''));
            $arah = strtolower(trim((string) ($row[$index['arah']] ?? '')));
            $jumlah = (float) ($row[$index['jumlah']] ?? 0);

            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) || ! in_array($arah, ['masuk', 'keluar'], true) || $jumlah <= 0) {
                continue;
            }
            if (! array_key_exists($kategori, $arah === 'masuk' ? LaporanTemplateService::KAS_MASUK : LaporanTemplateService::KAS_KELUAR)) {
                continue;
            }

            $kas->catat($arah, $jumlah, 'historis', null, 'Impor rekap historis', Carbon::createFromFormat('!Y-m', $bulan)->startOfMonth(), 'simpan_pinjam', $kategori);
            $count++;
        }

        $audit->record('kas.impor_historis', 'kas_transaksi', null, null, ['baris' => $count]);

        return back()->with('success', "{$count} baris kas historis diimpor.");
    }


    public function reverse(KasTransaksi $kas, Request $request, KasService $service, AuditLogger $audit)
    {
        if ($kas->source_type !== 'manual') {
            return back()->withErrors(['kas' => 'Hanya entri manual yang dapat dibalik.']);
        }
        $sudah = KasTransaksi::where('source_type', 'pembalik')->where('source_id', $kas->id)->exists();
        if ($sudah) {
            return back()->withErrors(['kas' => 'Entri ini sudah dibalik.']);
        }

        $balik = $service->catat(
            $kas->arah === 'masuk' ? 'keluar' : 'masuk',
            (float) $kas->amount,
            'pembalik',
            $kas->id,
            'Pembalik: '.($kas->note ?? ''),
            now(),
            $kas->unit,
            $kas->kategori,
        );
        $audit->record('kas.dibalik', 'kas_transaksi', $balik->id, null, ['asal' => $kas->id]);

        return back()->with('success', 'Entri kas dibalik.');
    }

    public function storeSaldo(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'jumlah' => ['required', 'numeric'],
        ]);
        $row = KasSaldoAwal::updateOrCreate(
            ['tahun' => $data['tahun'], 'unit' => 'simpan_pinjam'],
            ['jumlah' => $data['jumlah']]
        );
        $audit->record('kas.saldo_awal', 'kas_saldo_awal', $row->id, null, $data);

        return back()->with('success', 'Saldo awal kas disimpan.');
    }

    public function storeFisik(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'pemegang' => ['required', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'min:0'],
        ]);
        $row = KasFisik::create($data + ['created_by' => $request->user()->user_id]);
        $audit->record('kas.fisik', 'kas_fisik', $row->id, null, $data);

        return back()->with('success', 'Kas fisik dicatat.');
    }
}
