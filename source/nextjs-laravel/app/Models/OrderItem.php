<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'order_items';
    protected $primaryKey = 'order_item_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'order_id',
        'listing_id',
        'price_at_purchase',
        'passport_version_id',
        'product_name',
        'device_passport_code',
        'unit_price',
        'serial_number',
        'grade',
        'specs_snapshot',
    ];

    protected $casts = [
        'price_at_purchase' => 'decimal:0',
        'unit_price' => 'decimal:0',
        'specs_snapshot' => 'array',
    ];

    public function getProductNameAttribute(?string $value): ?string
    {
        return $value === null ? null : preg_replace('/\s*[·—–-]\s*(?:Demo|Mẫu test)\s*$/iu', '', $value);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id', 'listing_id');
    }

    public function passportVersion(): BelongsTo
    {
        return $this->belongsTo(PassportVersion::class, 'passport_version_id', 'version_id');
    }
}
