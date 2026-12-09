<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class Bagian extends Model
{
    use HasCreator;

    protected $table = 'bagian';

    protected $fillable = ['nama', 'induk_id', 'kepala_user_id', 'is_active', 'created_by'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function anggota()
    {
        return $this->hasMany(User::class, 'bagian_id');
    }

    public function induk()
    {
        return $this->belongsTo(Bagian::class, 'induk_id');
    }

    public function anak()
    {
        return $this->hasMany(Bagian::class, 'induk_id');
    }

    public function kepala()
    {
        return $this->belongsTo(User::class, 'kepala_user_id', 'user_id');
    }

    public function piutang()
    {
        return $this->hasMany(Piutang::class, 'bagian_id');
    }
}
