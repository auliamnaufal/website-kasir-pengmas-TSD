<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Model;

class StockOpname extends Model
{
    use HasCreator;

    protected $fillable = [
        'period',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'note',
    ];

    protected $casts = ['approved_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(StockOpnameLine::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }
}
