<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class TagihanPelunasan extends Model
{
    use HasCreator;

    protected $table = 'tagihan_pelunasan';

    protected $fillable = [
        'user_id',
        'bagian_id',
        'period',
        'amount',
        'method',
        'paid_at',
        'paid_by',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function bagian()
    {
        return $this->belongsTo(Bagian::class, 'bagian_id');
    }

    public function paidBy()
    {
        return $this->belongsTo(User::class, 'paid_by', 'user_id');
    }

    public function piutang()
    {
        return $this->hasMany(Piutang::class, 'pelunasan_id');
    }

    public function ownerType(): string
    {
        return $this->user_id !== null ? 'anggota' : 'bagian';
    }

    public function ownerName(): string
    {
        return $this->user?->name ?? $this->bagian?->nama ?? '-';
    }
}
