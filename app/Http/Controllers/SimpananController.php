<?php

namespace App\Http\Controllers;

use App\Models\Piutang;
use App\Models\Simpanan;
use App\Models\SimpananPokok;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SimpananService;
use Illuminate\Http\Request;

class SimpananController extends Controller
{
    public function __construct(private readonly SimpananService $simpananService)
    {
    }

    public function index()
    {
        $pokok = SimpananPokok::selectRaw("user_id, SUM(CASE WHEN arah = 'keluar' THEN -jumlah ELSE jumlah END) as total")
            ->groupBy('user_id')->pluck('total', 'user_id');
        $saldo = Simpanan::selectRaw("user_id, jenis, SUM(CASE WHEN arah = 'keluar' THEN -jumlah ELSE jumlah END) as total")
            ->groupBy('user_id', 'jenis')
            ->get()
            ->groupBy('user_id');

        $anggota = User::aktif()->orderBy('name')->get()
            ->map(function (User $user) use ($saldo, $pokok) {
                $baris = $saldo->get($user->user_id, collect());
                $wajib = (float) ($baris->firstWhere('jenis', 'wajib')->total ?? 0);
                $sukarela = (float) ($baris->firstWhere('jenis', 'sukarela')->total ?? 0);

                $pokokUser = (float) ($pokok[$user->user_id] ?? 0);

                return ['user' => $user, 'pokok' => $pokokUser, 'wajib' => $wajib, 'sukarela' => $sukarela, 'total' => $pokokUser + $wajib + $sukarela];
            });

        return view('contents.simpanan', [
            'anggota' => $anggota,
            'riwayat' => Simpanan::with('user')->latest('id')->limit(50)->get(),
            'periodeSekarang' => Piutang::periodFor(now()),
        ]);
    }

    public function generateWajib(Request $request)
    {
        $input = $request->validate(['periode' => ['required', 'date_format:Y-m']]);

        $dibuat = $this->simpananService->generateWajib($input['periode'], $request->user());

        return redirect()->route('simpanan.index')
            ->with('success', "{$dibuat} simpanan wajib dicatat untuk periode {$input['periode']}.");
    }

    public function storePokok(Request $request, AuditLogger $audit)
    {
        $input = $request->validate([
            'user_id' => ['required', 'exists:users,user_id'],
            'jumlah' => ['required', 'numeric', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $row = $this->simpananService->setorPokok(
            User::findOrFail($input['user_id']),
            (float) $input['jumlah'],
            now(),
            $request->user(),
            $input['keterangan'] ?? null,
        );
        $audit->record('simpanan_pokok.dibuat', 'simpanan_pokok', $row->id, null, $input);

        return redirect()->route('simpanan.index')->with('success', 'Simpanan pokok berhasil dicatat.');
    }

    public function tarikPokok(Request $request, AuditLogger $audit)
    {
        $input = $request->validate([
            'user_id' => ['required', 'exists:users,user_id'],
            'jumlah' => ['required', 'numeric', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $row = $this->simpananService->tarikPokok(
                User::findOrFail($input['user_id']),
                (float) $input['jumlah'],
                now(),
                $request->user(),
                $input['keterangan'] ?? null,
            );
            $audit->record('simpanan_pokok.ditarik', 'simpanan_pokok', $row->id, null, $input);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['jumlah' => $e->getMessage()]);
        }

        return redirect()->route('simpanan.index')->with('success', 'Pengembalian simpanan pokok dicatat.');
    }

    public function storeSukarela(Request $request, AuditLogger $audit)
    {
        $input = $request->validate([
            'user_id' => ['required', 'exists:users,user_id'],
            'jumlah' => ['required', 'numeric', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $row = $this->simpananService->setorSukarela(
            User::findOrFail($input['user_id']),
            (float) $input['jumlah'],
            now(),
            $input['keterangan'] ?? null,
            $request->user(),
        );
        $audit->record('simpanan_sukarela.dibuat', 'simpanan', $row->id, null, $input);

        return redirect()->route('simpanan.index')->with('success', 'Simpanan sukarela berhasil dicatat.');
    }
}
