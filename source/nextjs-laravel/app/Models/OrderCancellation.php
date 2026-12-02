<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrderCancellation extends Model
{
    use HasUuids;
    protected $primaryKey = 'cancellation_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['events' => 'array', 'refund_amount' => 'decimal:0', 'reviewed_at' => 'datetime', 'received_at' => 'datetime', 'refunded_at' => 'datetime'];
    public function order() { return $this->belongsTo(Order::class, 'order_id', 'order_id'); }
}
