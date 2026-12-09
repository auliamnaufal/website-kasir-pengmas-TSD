<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KasSaldoAwal extends Model
{
    protected $table = 'kas_saldo_awal';

    protected $fillable = ['tahun', 'unit', 'jumlah'];

    protected $casts = ['jumlah' => 'float'];
}
