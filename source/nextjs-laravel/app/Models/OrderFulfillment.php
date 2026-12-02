<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderFulfillment extends Model
{
    protected $guarded = [];

    protected $casts = ['events' => 'array'];
}
