<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class Piutang extends Model
{
    use HasCreator;

    public const SOURCE_LABELS = [
        'pembelian' => 'Pembelian',
        'pinjaman' => 'Angsuran pinjaman',
        'kredit' => 'Kredit barang',
        'penyesuaian' => 'Penyesuaian',
    ];

    protected $table = 'piutang';

    protected $fillable = [
        'user_id',
        'bagian_id',
        'source_type',
        'source_id',
        'amount',
        'keterangan',
        'status',
        'period',
        'pelunasan_id',
        'settled_at',
        'settled_by',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'settled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Exactly one owner per row (spec §6.2). The DB check constraint backs
        // this in MySQL; this guard also covers SQLite and every code path that
        // does not go through form validation.
        static::saving(function (Piutang $piutang) {
            $hasUser = $piutang->user_id !== null;
            $hasBagian = $piutang->bagian_id !== null;

            if ($hasUser === $hasBagian) {
                throw new InvalidArgumentException('Piutang harus memiliki tepat satu pemilik: anggota atau bagian.');
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function bagian()
    {
        return $this->belongsTo(Bagian::class, 'bagian_id');
    }

    public function pelunasan()
    {
        return $this->belongsTo(TagihanPelunasan::class, 'pelunasan_id');
    }

    public function settledBy()
    {
        return $this->belongsTo(User::class, 'settled_by', 'user_id');
    }

    public function scopeBelumLunas($query)
    {
        return $query->where('status', 'belum_lunas');
    }

    /** Baris yang membentuk tagihan belanja (bukan angsuran pinjaman/kredit). */
    public function scopeTagihan($query)
    {
        return $query->whereIn('source_type', ['pembelian', 'penyesuaian']);
    }

    public function ownerType(): string
    {
        return $this->user_id !== null ? 'anggota' : 'bagian';
    }

    public function ownerId(): int
    {
        return (int) ($this->user_id ?? $this->bagian_id);
    }

    public function ownerName(): string
    {
        return $this->user?->name ?? $this->bagian?->nama ?? '-';
    }

    public function ownerNumber(): ?string
    {
        return $this->user?->nomor_anggota;
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[$this->source_type] ?? $this->source_type;
    }

    /**
     * Cutoff-period convention (spec issue #3/#9): a period window runs from
     * the 16th of the PREVIOUS month through the 15th of THIS month, and is
     * labeled ("Y-m") by the month containing its CLOSING day (the 15th) —
     * not the month containing its opening day (the 16th). So:
     *
     *   - day <= 15 -> window closes on the 15th of THIS month -> period = this month
     *   - day >= 16 -> window closes on the 15th of NEXT month -> period = next month
     */
    public static function periodForOwner(?string $ownerType, DateTimeInterface $date): string
    {
        return $ownerType === 'bagian'
            ? Carbon::instance($date)->format('Y-m')
            : self::periodFor($date);
    }

    public static function periodFor(DateTimeInterface $date): string
    {
        $carbon = Carbon::instance($date);

        return $carbon->day >= 16
            ? $carbon->copy()->addMonth()->format('Y-m')
            : $carbon->format('Y-m');
    }
}
