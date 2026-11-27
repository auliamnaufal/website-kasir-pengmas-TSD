<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderDetail extends Model
{
    use HasFactory;

    // Specify the table name (optional if Laravel naming convention is followed)
    protected $table = 'order_details';

    // Specify the primary key if different from 'id'
    protected $primaryKey = 'order_detail_id';

    // Define fillable columns
    protected $fillable = ['order_id', 'product_id', 'quantity', 'unit_price', 'unit_cost'];

    // Relationship to the Order model
    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function batches()
    {
        return $this->hasMany(OrderDetailBatch::class, 'order_detail_id', 'order_detail_id');
    }

    public function returns()
    {
        return $this->hasMany(ReturnItem::class, 'order_detail_id', 'order_detail_id');
    }

    // Relationship to the Product model
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    // public function order()
    // {
    //     return $this->belongsTo(Order::class);
    // }
}
