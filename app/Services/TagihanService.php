<?php

namespace App\Services;

use App\Models\Piutang;
use App\Models\TagihanPelunasan;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TagihanService
{
    public function __construct(
        private AuditLogger $audit,
        private KasService $kas,
    ) {}

    /** Pending belanja+penyesuaian rows for one owner and period. */
    public function pendingRows(string $ownerType, int $ownerId, string $period): Collection
    {
        return $this->ownerQuery($ownerType, $ownerId)
            ->tagihan()
            ->belumLunas()
            ->where('period', $period)
            ->orderBy('id')
            ->get();
    }

    public function lunasi(
        User $actor,
        string $ownerType,
        int $ownerId,
        string $period,
        string $method,
        ?string $note = null,
        ?DateTimeInterface $paidAt = null,
    ): TagihanPelunasan {
        $paidAt = $paidAt ? Carbon::instance($paidAt) : now();

        return DB::transaction(function () use ($actor, $ownerType, $ownerId, $period, $method, $note, $paidAt) {
            $rows = $this->ownerQuery($ownerType, $ownerId)
                ->tagihan()
                ->belumLunas()
                ->where('period', $period)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                throw ValidationException::withMessages([
                    'period' => 'Tidak ada tagihan yang belum lunas untuk pemilik dan periode ini.',
                ]);
            }

            $alreadySettled = TagihanPelunasan::where('period', $period)
                ->when($ownerType === 'anggota', fn ($q) => $q->where('user_id', $ownerId), fn ($q) => $q->where('bagian_id', $ownerId))
                ->lockForUpdate()
                ->exists();

            if ($alreadySettled) {
                throw ValidationException::withMessages([
                    'period' => 'Pelunasan untuk pemilik dan periode ini sudah dicatat.',
                ]);
            }

            $total = round((float) $rows->sum('amount'), 2);

            if ($total < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Total tagihan negatif; periksa baris penyesuaian.',
                ]);
            }

            $pelunasan = TagihanPelunasan::create([
                'user_id' => $ownerType === 'anggota' ? $ownerId : null,
                'bagian_id' => $ownerType === 'bagian' ? $ownerId : null,
                'period' => $period,
                'amount' => $total,
                'method' => $method,
                'paid_at' => $paidAt,
                'paid_by' => $actor->user_id,
                'note' => $note,
                'created_by' => $actor->user_id,
            ]);

            foreach ($rows as $row) {
                $row->update([
                    'status' => 'lunas',
                    'settled_at' => $paidAt,
                    'settled_by' => $actor->user_id,
                    'pelunasan_id' => $pelunasan->id,
                ]);
            }

            $this->audit->record('tagihan.dilunasi', 'tagihan_pelunasan', $pelunasan->id, null, [
                'pemilik' => "{$ownerType}:{$ownerId}",
                'period' => $period,
                'amount' => $total,
                'method' => $method,
                'baris' => $rows->pluck('id')->all(),
            ]);

            if ($method === 'tunai' && $total > 0) {
                $this->kas->catat('masuk', $total, 'tagihan_pelunasan', $pelunasan->id, $note, $paidAt);
            }

            return $pelunasan;
        });
    }

    /**
     * Koreksi append-only: a new signed row, never an edit of the original.
     */
    public function penyesuaian(
        User $admin,
        string $ownerType,
        int $ownerId,
        string $period,
        float $amount,
        string $keterangan,
    ): Piutang {
        $settled = TagihanPelunasan::where('period', $period)
            ->when($ownerType === 'anggota', fn ($q) => $q->where('user_id', $ownerId), fn ($q) => $q->where('bagian_id', $ownerId))
            ->exists();

        if ($settled) {
            throw ValidationException::withMessages([
                'period' => 'Periode ini sudah dilunasi; pilih periode yang belum dilunasi untuk penyesuaian.',
            ]);
        }

        $row = Piutang::create([
            'user_id' => $ownerType === 'anggota' ? $ownerId : null,
            'bagian_id' => $ownerType === 'bagian' ? $ownerId : null,
            'source_type' => 'penyesuaian',
            'source_id' => 0,
            'amount' => $amount,
            'keterangan' => $keterangan,
            'status' => 'belum_lunas',
            'period' => $period,
            'created_by' => $admin->user_id,
        ]);

        $this->audit->record('tagihan.disesuaikan', 'piutang', $row->id, null, [
            'pemilik' => "{$ownerType}:{$ownerId}",
            'period' => $period,
            'amount' => $amount,
            'keterangan' => $keterangan,
        ]);

        return $row;
    }

    /**
     * Rows grouped per owner+period for the tagihan report (§6.5).
     */
    public function grouped(
        ?string $period = null,
        ?string $ownerType = null,
        ?int $ownerId = null,
        ?string $status = null,
    ): Collection {
        $query = Piutang::tagihan()
            ->with(['user', 'bagian', 'pelunasan'])
            ->orderByDesc('period')
            ->orderBy('id');

        if ($period) {
            $query->where('period', $period);
        }

        if ($ownerType && $ownerId) {
            $query = $this->applyOwner($query, $ownerType, $ownerId);
        }

        if ($status === 'lunas') {
            $query->where('status', 'lunas');
        } elseif ($status === 'belum_lunas') {
            $query->where('status', 'belum_lunas');
        }

        return $query->get()
            ->groupBy(fn (Piutang $p) => $p->ownerType().':'.$p->ownerId().'|'.$p->period)
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $allSettled = $rows->every(fn (Piutang $p) => $p->status === 'lunas');

                return [
                    'owner_type' => $first->ownerType(),
                    'owner_id' => $first->ownerId(),
                    'owner_name' => $first->ownerName(),
                    'owner_number' => $first->ownerNumber(),
                    'period' => $first->period,
                    'rows' => $rows,
                    'count' => $rows->count(),
                    'total' => round((float) $rows->sum('amount'), 2),
                    'status' => $allSettled ? 'lunas' : 'belum_lunas',
                    'settled_at' => $rows->max('settled_at'),
                ];
            })
            ->values();
    }

    public function ownerQuery(string $ownerType, int $ownerId)
    {
        return $this->applyOwner(Piutang::query(), $ownerType, $ownerId);
    }

    private function applyOwner($query, string $ownerType, int $ownerId)
    {
        return $ownerType === 'bagian'
            ? $query->where('bagian_id', $ownerId)->whereNull('user_id')
            : $query->where('user_id', $ownerId)->whereNull('bagian_id');
    }
}
