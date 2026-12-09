<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;

class User extends Authenticatable
{
    use Notifiable;

    public const ROLES = ['admin', 'kasir', 'anggota'];

    public const KELOMPOK_PENAGIHAN = [
        'pegawai_pdam' => 'Pegawai PDAM',
        'capeg_pdam' => 'Capeg PDAM',
        'karyawan_koperasi' => 'Karyawan Koperasi',
    ];

    protected $table = 'users';

    protected $primaryKey = 'user_id';

    protected $fillable = [
        'nomor_anggota',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'jabatan',
        'bagian_id',
        'kelompok_penagihan',
        'is_active',
        'must_change_password',
        'created_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'must_change_password' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty('nomor_anggota')) {
                throw new InvalidArgumentException('Nomor anggota tidak dapat diubah setelah dibuat.');
            }
        });
    }

    public function bagian()
    {
        return $this->belongsTo(Bagian::class, 'bagian_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    // This user's jabatan_configs row, matched by jabatan name (jabatan_configs
    // has no foreign-id column to key off of).
    public function jabatanConfig()
    {
        return $this->hasOne(JabatanConfig::class, 'jabatan', 'jabatan');
    }

    // Hierarchy level of this user's jabatan, per jabatan_configs. Missing/unconfigured
    // jabatan is treated as the lowest rung (0), never as "unrestricted".
    public function jabatanLevel(): int
    {
        return (int) ($this->jabatanConfig?->level ?? 0);
    }

    public const LOGIN_ROLES = ['admin', 'kasir'];

    /** Only Admin and Kasir may authenticate; anggota rows are data only. */
    public function canLogin(): bool
    {
        return in_array($this->role, self::LOGIN_ROLES, true)
            && $this->password !== null
            && $this->is_active;
    }

    public function getHomeRouteAttribute(): string
    {
        return match ($this->role) {
            'admin' => route('admin.dashboard'),
            'kasir' => route('kasir.index'),
            default => route('login'),
        };
    }
}
