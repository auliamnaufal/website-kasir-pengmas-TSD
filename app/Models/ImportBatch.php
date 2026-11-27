<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use HasCreator;

    protected $fillable = [
        'type',
        'mode',
        'file_name',
        'hash',
        'total_rows',
        'failed_rows',
        'errors',
        'notes',
        'created_by',
    ];

    protected $casts = ['errors' => 'array', 'notes' => 'array'];
}
