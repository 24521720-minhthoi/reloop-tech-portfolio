<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,Concerns\HasUuids};
class CarrierShipment extends Model {
    use HasUuids;
    protected $guarded=[];
    protected $hidden=['request_data'];
    protected $casts=['parcel'=>'array','request_data'=>'array','cod_amount'=>'integer','quoted_fee'=>'integer','actual_fee'=>'integer','carrier_updated_at'=>'datetime','synced_at'=>'datetime','reconciled_at'=>'datetime'];
    public function order(){return $this->belongsTo(Order::class,'order_id','order_id');}
    public function tradeRequest(){return $this->belongsTo(TradeInRequest::class,'trade_request_id','request_id');}
    public function orderReturn(){return $this->belongsTo(OrderReturn::class,'order_return_id','return_id');}
    public function lockKey():string{return $this->trade_request_id?'carrier-trade-'.$this->trade_request_id:'carrier-order-'.($this->order_return_id?$this->orderReturn->order_id:$this->order_id);}
    public function events(){return $this->hasMany(CarrierEvent::class,'shipment_id');}
}
