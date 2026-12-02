<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturn extends Model
{
    use HasUuids;

    protected $table = 'order_returns';

    protected $primaryKey = 'return_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['evidence_files' => 'array', 'refund_amount' => 'decimal:0', 'carrier_pickup_address'=>'array', 'inspection'=>'array', 'review_due_at'=>'datetime', 'ship_by'=>'datetime', 'received_at'=>'datetime'];

    public function carrierShipments() { return $this->hasMany(CarrierShipment::class, 'order_return_id', 'return_id'); }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id', 'listing_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderReturnEvent::class, 'return_id', 'return_id')->orderBy('created_at')->orderBy('event_id');
    }
}
