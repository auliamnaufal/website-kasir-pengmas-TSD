<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class StockReceipt extends Model
{
    use HasCreator;

    protected $fillable = ['received_at', 'supplier_name', 'note', 'created_by'];

    protected $casts = ['received_at' => 'datetime'];

    public function batches()
    {
        return $this->hasMany(ProductBatch::class);
    }
}
