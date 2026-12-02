<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrderReturnEvent extends Model
{
    use HasUuids;

    protected $table = 'order_return_events';

    protected $primaryKey = 'event_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['return_id', 'status', 'note'];
}
