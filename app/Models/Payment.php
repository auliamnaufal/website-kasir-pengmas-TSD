<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasCreator, HasFactory;

    protected $primaryKey = 'payment_id';

    protected $fillable = [
        'order_id',
        'payment_date',
        'payment_amount',
        'payment_method',
        'created_by',
    ];

    protected $casts = [
        'payment_date' => 'datetime',
        'payment_amount' => 'float',
    ];

    // A payment belongs to an order
    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }
}
