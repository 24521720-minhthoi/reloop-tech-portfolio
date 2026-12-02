<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TradeInTracking extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'trade_in_trackings';
    protected $primaryKey = 'tracking_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'request_id',
        'tracking_code',
        'status',
        'title',
        'description',
        'location',
        'event_time',
    ];

    protected $casts = [
        'event_time' => 'datetime',
    ];

    public function tradeInRequest(): BelongsTo
    {
        return $this->belongsTo(TradeInRequest::class, 'request_id', 'request_id');
    }
}
