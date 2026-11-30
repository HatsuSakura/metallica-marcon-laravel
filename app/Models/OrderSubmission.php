<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderSubmission extends Model
{
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    protected $guarded = ['id'];

    protected $casts = ['base_context' => 'object', 'groups' => 'array', 'sources' => 'array', 'review' => 'array', 'version' => 'integer'];
}
