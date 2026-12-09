<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KasFisik extends Model
{
    protected $table = 'kas_fisik';

    protected $fillable = ['tanggal', 'pemegang', 'jumlah', 'created_by'];

    protected $casts = ['tanggal' => 'date', 'jumlah' => 'float'];
}
