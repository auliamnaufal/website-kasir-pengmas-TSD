<?php

namespace App\Http\Controllers;

use App\Models\KreditAngsuran;
use App\Models\PinjamanAngsuran;
use App\Models\Piutang;
use App\Services\KreditService;
use App\Services\PinjamanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PiutangController extends Controller
{
    /** Tagihan milik anggota yang sedang login, dikelompokkan per periode. */
    public function mine(Request $request)
    {
        $piutang = Piutang::where('user_id', $request->user()->user_id)
            ->orderByDesc('period')
            ->orderBy('id')
            ->get()
            ->groupBy('period');

        return view('contents.tagihan-saya', [
            'piutangPerPeriode' => $piutang,
        ]);
    }

    // Tandai piutang sebagai lunas (admin/kasir — lihat middleware role di routes/web.php).
    // Piutang yang sudah lunas tidak bisa ditandai ulang: settled_at/settled_by adalah jejak
    // audit siapa & kapan pertama kali melunasi (spec #3 story 18), jadi direject (422)
    // alih-alih ditimpa diam-diam oleh klik kedua.
    public function tandaiLunas(Piutang $piutang, PinjamanService $pinjamanService, KreditService $kreditService)
    {
        if ($piutang->status === 'lunas') {
            throw ValidationException::withMessages([
                'status' => 'Piutang ini sudah ditandai lunas sebelumnya.',
            ]);
        }

        // Piutang angsuran pinjaman (P2): lunasi lewat PinjamanService supaya angsuran
        // dan status pinjamannya ikut berubah, dan urutan angsuran tetap dijaga.
        if ($piutang->source_type === 'pinjaman') {
            $angsuran = PinjamanAngsuran::findOrFail($piutang->source_id);
            $pinjamanService->bayarAngsuran($angsuran, auth()->user());

            return redirect()->back()->with('success', 'Piutang dan angsuran pinjaman berhasil ditandai lunas.');
        }

        // Piutang angsuran kredit barang (P3): sama, lewat KreditService.
        if ($piutang->source_type === 'kredit') {
            $angsuran = KreditAngsuran::findOrFail($piutang->source_id);
            $kreditService->bayarAngsuran($angsuran, auth()->user());

            return redirect()->back()->with('success', 'Piutang dan angsuran kredit berhasil ditandai lunas.');
        }

        // Tagihan belanja/potong gaji dilunasi per pemilik+periode lewat
        // TagihanService (method, kas, satu pelunasan untuk semua baris).
        // Baris individual tidak boleh ditandai lunas di sini.
        throw ValidationException::withMessages([
            'status' => 'Gunakan halaman Tagihan untuk mencatat pelunasan per pemilik dan periode.',
        ]);
    }
}
