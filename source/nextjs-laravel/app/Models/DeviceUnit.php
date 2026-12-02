<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DeviceUnit extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'device_units';
    protected $primaryKey = 'device_unit_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'model_id',
        'ownership_status',
        'physical_status',
    ];

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class, 'model_id', 'model_id');
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(DeviceIdentifier::class, 'device_unit_id', 'device_unit_id');
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(LifecycleCycle::class, 'device_unit_id', 'device_unit_id');
    }

    public function custodyRecords(): HasMany
    {
        return $this->hasMany(CustodyRecord::class, 'device_unit_id', 'device_unit_id');
    }

    public function passport(): HasOne
    {
        return $this->hasOne(DevicePassport::class, 'device_unit_id', 'device_unit_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'device_unit_id', 'device_unit_id');
    }
}
