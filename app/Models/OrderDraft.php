<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDraft extends Model
{
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'protected_fields' => 'array', 'sources' => 'array', 'version' => 'integer'];
}
