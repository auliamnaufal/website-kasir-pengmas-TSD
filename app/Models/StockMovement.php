<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use HasCreator;

    protected $fillable = [
        'product_id',
        'batch_id',
        'type',
        'qty',
        'unit_cost',
        'reason',
        'reference_type',
        'reference_id',
        'occurred_at',
        'created_by',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'unit_cost' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
