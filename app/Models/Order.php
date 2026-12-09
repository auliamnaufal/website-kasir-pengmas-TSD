<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasCreator, HasFactory;

    protected $primaryKey = 'order_id';

    public $incrementing = true;

    protected $casts = [
        'order_date' => 'datetime',
    ];

    protected $fillable = [
        'user_id',
        'pembeli_user_id',
        'peminta_user_id',
        'peruntukan',
        'diminta_oleh',
        'order_date',
        'created_by',
    ];

    // Owner of the receivable (potong gaji to a member only).
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** Member who bought (NULL = general public). */
    public function pembeli()
    {
        return $this->belongsTo(User::class, 'pembeli_user_id', 'user_id');
    }

    /** Member who requested an office purchase. */
    public function peminta()
    {
        return $this->belongsTo(User::class, 'peminta_user_id', 'user_id');
    }

    public function pemintaLabel(): ?string
    {
        return $this->peminta?->name ?? $this->diminta_oleh;
    }

    // An order can have many order details
    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class, 'order_id', 'order_id');
    }

    // An order has one payment
    public function payments()
    {
        return $this->hasOne(Payment::class, 'order_id', 'order_id');
    }

    // public function orderDetails()
    // {
    //     return $this->hasMany(OrderDetail::class);
    // }

    // public function payments()
    // {
    //     return $this->hasMany(Payment::class);
    // }
}
