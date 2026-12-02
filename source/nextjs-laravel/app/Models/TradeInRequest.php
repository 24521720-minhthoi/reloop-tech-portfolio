<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TradeInRequest extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'trade_in_requests';
    protected $primaryKey = 'request_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'model_id',
        'status',
        'preliminary_price',
        'cosmetic_condition',
        'screen_status',
        'battery_status',
        'accessories',
        'storage_gb',
        'summary_selections',
        'preliminary_basis',
        'quote_expires_at',
        'delivery_method',
        'pickup_address',
        'pickup_contact_name',
        'pickup_contact_phone',
        'tracking_code',
        'logistics_status',
    ];

    protected $casts = [
        'carrier_pickup_address' => 'array',
        'carrier_return_address' => 'array',
        'carrier_address_version' => 'integer',
        'payout_details' => 'encrypted:array',
        'preliminary_price' => 'decimal:0',
        'storage_gb' => 'integer',
        'summary_selections' => 'array',
        'preliminary_basis' => 'array',
        'quote_expires_at' => 'datetime',
    ];

    protected $appends = [
        'tracking_timeline',
    ];
    protected $hidden = ['payout_details'];

    public function getTrackingTimelineAttribute(): array
    {
        return $this->trackings->map(function ($event) {
            return [
                'status' => $event->status,
                'title' => $event->title,
                'description' => $event->description,
                'location' => $event->location,
                'event_time' => $event->event_time?->toIso8601String(),
            ];
        })->values()->all();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class, 'model_id', 'model_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'request_id', 'request_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'request_id', 'request_id');
    }

    public function latestInspection(): HasOne
    {
        return $this->hasOne(Inspection::class, 'request_id', 'request_id')->latestOfMany('created_at');
    }

    public function valuations()
    {
        return $this->hasManyThrough(Valuation::class, Inspection::class, 'request_id', 'inspection_id', 'request_id', 'inspection_id');
    }

    public function trackings(): HasMany
    {
        return $this->hasMany(TradeInTracking::class, 'request_id', 'request_id')->orderBy('event_time', 'asc');
    }

    public function reverseShipments(): HasMany
    {
        return $this->hasMany(ReverseShipment::class, 'request_id', 'request_id');
    }

    public function reverseShipment(): HasOne
    {
        return $this->hasOne(ReverseShipment::class, 'request_id', 'request_id')->latest('created_at');
    }

    public function custodyRecords(): HasMany
    {
        return $this->hasMany(CustodyRecord::class, 'request_id', 'request_id');
    }
    public function carrierShipments(): HasMany{return $this->hasMany(CarrierShipment::class,'trade_request_id','request_id');}
}
