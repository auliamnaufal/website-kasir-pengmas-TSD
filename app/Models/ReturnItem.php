<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class ReturnItem extends Model
{
    use HasCreator;

    protected $table = 'returns';

    protected $fillable = [
        'type',
        'order_detail_id',
        'batch_id',
        'product_id',
        'qty',
        'condition',
        'refund_amount',
        'refund_method',
        'credit_note_ref',
        'piutang_id',
        'reason',
        'created_by',
        'occurred_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'refund_amount' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }

    public function piutang()
    {
        return $this->belongsTo(Piutang::class, 'piutang_id');
    }

    public function orderDetail()
    {
        return $this->belongsTo(OrderDetail::class, 'order_detail_id', 'order_detail_id');
    }
}
