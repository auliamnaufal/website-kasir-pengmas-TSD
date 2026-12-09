<?php

namespace App\Services;

use App\Models\Piutang;
use App\Models\Simpanan;
use App\Models\SimpananPokok;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Simpanan wajib (nominal per jabatan, dari jabatan_configs) dan simpanan
 * sukarela. Periode mengikuti konvensi cutoff P1 (Piutang::periodFor).
 */
class SimpananService
{
    public function __construct(private readonly KasService $kas) {}

    /**
     * Catat simpanan wajib periode $periode untuk setiap anggota yang
     * jabatannya terkonfigurasi. Aman dijalankan berulang: anggota yang sudah
     * punya simpanan wajib di periode itu dilewati.
     *
     * @return int jumlah setoran baru yang dibuat
     */
    public function generateWajib(string $periode, ?User $oleh = null): int
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw new InvalidArgumentException('Periode harus berformat YYYY-MM.');
        }

        $anggota = User::whereNotNull('jabatan')->with('jabatanConfig')->get()
            ->filter(fn (User $user) => (float) ($user->jabatanConfig?->simpanan_wajib ?? 0) > 0);

        return DB::transaction(function () use ($anggota, $periode, $oleh) {
            $sudahAda = Simpanan::where('jenis', 'wajib')->where('periode', $periode)
                ->pluck('user_id')->all();

            $dibuat = 0;
            foreach ($anggota as $user) {
                if (in_array($user->user_id, $sudahAda)) {
                    continue;
                }
                $simpanan = Simpanan::create([
                    'user_id' => $user->user_id,
                    'jenis' => 'wajib',
                    'arah' => 'masuk',
                    'jumlah' => $user->jabatanConfig->simpanan_wajib,
                    'tanggal' => now()->toDateString(),
                    'periode' => $periode,
                    'keterangan' => "Simpanan wajib {$user->jabatan}",
                    'dibuat_oleh' => $oleh?->user_id,
                ]);
                $this->kas->catat('masuk', (float) $simpanan->jumlah, 'simpanan_wajib', $simpanan->id, 'Simpanan wajib '.$periode, $simpanan->tanggal, 'simpan_pinjam', 'simpanan_wajib');
                $dibuat++;
            }

            return $dibuat;
        });
    }

    public function setorSukarela(
        User $anggota,
        float $jumlah,
        CarbonInterface $tanggal,
        ?string $keterangan = null,
        ?User $oleh = null,
        ?string $sumberType = null,
        ?int $sumberId = null,
        bool $catatKas = true,
    ): Simpanan {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah simpanan harus lebih dari 0.');
        }

        $simpanan = Simpanan::create([
            'user_id' => $anggota->user_id,
            'jenis' => 'sukarela',
            'arah' => 'masuk',
            'jumlah' => round($jumlah, 2),
            'tanggal' => $tanggal->toDateString(),
            'periode' => Piutang::periodFor($tanggal),
            'sumber_type' => $sumberType,
            'sumber_id' => $sumberId,
            'keterangan' => $keterangan,
            'dibuat_oleh' => $oleh?->user_id,
        ]);

        if ($catatKas) {
            $this->kas->catat('masuk', (float) $simpanan->jumlah, 'simpanan_sukarela', $simpanan->id, $keterangan, $simpanan->tanggal, 'simpan_pinjam', 'simpanan_sukarela');
        }

        return $simpanan;
    }


    public function tarik(User $anggota, string $jenis, float $jumlah, CarbonInterface $tanggal, ?User $oleh = null, ?string $keterangan = null): Simpanan
    {
        if (! in_array($jenis, ['wajib', 'sukarela'], true)) {
            throw new InvalidArgumentException('Jenis simpanan yang dapat ditarik adalah wajib atau sukarela.');
        }
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah penarikan harus lebih dari 0.');
        }

        $saldo = (float) Simpanan::where('user_id', $anggota->user_id)->where('jenis', $jenis)
            ->selectRaw("SUM(CASE WHEN arah = 'keluar' THEN -jumlah ELSE jumlah END) as total")->value('total');
        if ($jumlah > max(0, $saldo)) {
            throw new InvalidArgumentException('Saldo simpanan tidak mencukupi.');
        }

        $row = Simpanan::create([
            'user_id' => $anggota->user_id,
            'jenis' => $jenis,
            'arah' => 'keluar',
            'jumlah' => round($jumlah, 2),
            'tanggal' => $tanggal->toDateString(),
            'periode' => Piutang::periodFor($tanggal),
            'keterangan' => $keterangan ?? 'Pengembalian simpanan',
            'dibuat_oleh' => $oleh?->user_id,
        ]);

        $this->kas->catat('keluar', (float) $row->jumlah, 'pengembalian_simpanan', $row->id, $row->keterangan, $row->tanggal, 'simpan_pinjam', 'pengembalian_simpanan');

        return $row;
    }

    public function setorPokok(User $anggota, float $jumlah, CarbonInterface $tanggal, ?User $oleh = null, ?string $keterangan = null): SimpananPokok
    {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah simpanan pokok harus lebih dari 0.');
        }

        $row = SimpananPokok::create([
            'user_id' => $anggota->user_id,
            'jumlah' => round($jumlah, 2),
            'arah' => 'masuk',
            'tanggal' => $tanggal->toDateString(),
            'keterangan' => $keterangan ?? 'Simpanan pokok',
            'dibuat_oleh' => $oleh?->user_id,
        ]);

        $this->kas->catat('masuk', (float) $row->jumlah, 'simpanan_pokok', $row->id, $row->keterangan, $row->tanggal, 'simpan_pinjam', 'simpanan_pokok');

        return $row;
    }

    public function tarikPokok(User $anggota, float $jumlah, CarbonInterface $tanggal, ?User $oleh = null, ?string $keterangan = null): SimpananPokok
    {
        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah penarikan simpanan pokok harus lebih dari 0.');
        }

        $saldo = (float) SimpananPokok::where('user_id', $anggota->user_id)->where('arah', 'masuk')->sum('jumlah')
            - (float) SimpananPokok::where('user_id', $anggota->user_id)->where('arah', 'keluar')->sum('jumlah');

        if ($jumlah > max(0, $saldo)) {
            throw new InvalidArgumentException('Saldo simpanan pokok tidak mencukupi.');
        }

        $row = SimpananPokok::create([
            'user_id' => $anggota->user_id,
            'jumlah' => round($jumlah, 2),
            'arah' => 'keluar',
            'tanggal' => $tanggal->toDateString(),
            'keterangan' => $keterangan ?? 'Pengembalian simpanan pokok',
            'dibuat_oleh' => $oleh?->user_id,
        ]);

        $this->kas->catat('keluar', (float) $row->jumlah, 'pengembalian_simpanan', $row->id, $row->keterangan, $row->tanggal, 'simpan_pinjam', 'pengembalian_simpanan');

        return $row;
    }

    /** @return array{wajib: float, sukarela: float, total: float} */
    public function saldo(User $anggota): array
    {
        $perJenis = Simpanan::where('user_id', $anggota->user_id)
            ->selectRaw("jenis, SUM(CASE WHEN arah = 'keluar' THEN -jumlah ELSE jumlah END) as total")
            ->groupBy('jenis')
            ->pluck('total', 'jenis');

        $wajib = round((float) ($perJenis['wajib'] ?? 0), 2);
        $sukarela = round((float) ($perJenis['sukarela'] ?? 0), 2);
        $pokok = round((float) SimpananPokok::where('user_id', $anggota->user_id)->where('arah', 'masuk')->sum('jumlah')
            - (float) SimpananPokok::where('user_id', $anggota->user_id)->where('arah', 'keluar')->sum('jumlah'), 2);

        return ['pokok' => $pokok, 'wajib' => $wajib, 'sukarela' => $sukarela, 'total' => round($pokok + $wajib + $sukarela, 2)];
    }
}
