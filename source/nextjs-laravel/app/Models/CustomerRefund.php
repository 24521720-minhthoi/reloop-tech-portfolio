<?php
namespace App\Models;

use Illuminate\Database\Eloquent\{Model, Concerns\HasUuids};

class CustomerRefund extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $hidden = ['beneficiary', 'preparation_token'];
    protected $casts = ['beneficiary'=>'encrypted:array', 'events'=>'array', 'cash_amount'=>'integer', 'wallet_amount'=>'integer', 'details_version'=>'integer', 'prepared_at'=>'datetime', 'completed_at'=>'datetime'];
    public function order() { return $this->belongsTo(Order::class, 'order_id', 'order_id'); }
    public function orderReturn() { return $this->belongsTo(OrderReturn::class, 'order_return_id', 'return_id'); }
    public function cancellation() { return $this->belongsTo(OrderCancellation::class, 'cancellation_id', 'cancellation_id'); }
}
