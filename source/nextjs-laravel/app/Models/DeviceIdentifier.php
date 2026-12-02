<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceIdentifier extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'device_identifiers';
    protected $primaryKey = 'identifier_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'device_unit_id',
        'serial_number',
        'imei',
    ];

    public function deviceUnit(): BelongsTo
    {
        return $this->belongsTo(DeviceUnit::class, 'device_unit_id', 'device_unit_id');
    }
}
