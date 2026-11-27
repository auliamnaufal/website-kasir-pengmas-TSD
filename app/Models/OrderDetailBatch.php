<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDetailBatch extends Model
{
    protected $table = 'order_detail_batches';

    protected $fillable = ['order_detail_id', 'batch_id', 'qty', 'unit_cost'];

    protected $casts = ['unit_cost' => 'float'];

    public function orderDetail()
    {
        return $this->belongsTo(OrderDetail::class, 'order_detail_id', 'order_detail_id');
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
