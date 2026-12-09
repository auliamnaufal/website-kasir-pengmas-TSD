<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class KasTransaksi extends Model
{
    use HasCreator;

    protected $table = 'kas_transaksi';

    protected $fillable = [
        'arah',
        'amount',
        'unit',
        'kategori',
        'source_type',
        'source_id',
        'occurred_at',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'occurred_at' => 'datetime',
    ];
}
