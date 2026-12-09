<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PinjamanAngsuranPembayaran extends Model
{
    protected $table = 'pinjaman_angsuran_pembayaran';

    protected $fillable = [
        'pinjaman_angsuran_id', 'jumlah', 'dibayar_pada', 'sumber', 'catatan', 'created_by',
    ];

    protected $casts = ['dibayar_pada' => 'datetime', 'jumlah' => 'float'];

    public function angsuran()
    {
        return $this->belongsTo(PinjamanAngsuran::class, 'pinjaman_angsuran_id');
    }
}
