<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockOpnameLine extends Model
{
    protected $fillable = [
        'stock_opname_id',
        'product_id',
        'batch_id',
        'system_qty',
        'counted_qty',
        'difference',
    ];

    public function opname()
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
