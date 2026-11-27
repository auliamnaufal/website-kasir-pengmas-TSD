<?php

namespace App\Models\Concerns;

trait HasCreator
{
    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by', 'user_id');
    }
}
