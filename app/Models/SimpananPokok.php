<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpananPokok extends Model
{
    protected $table = 'simpanan_pokok';

    protected $fillable = ['user_id', 'jumlah', 'arah', 'tanggal', 'keterangan', 'dibuat_oleh'];

    protected $casts = ['tanggal' => 'date', 'jumlah' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
