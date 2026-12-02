<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DevicePassport extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'device_passports';
    protected $primaryKey = 'passport_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'device_unit_id',
        'current_version',
        'status',
    ];

    protected $casts = [
        'current_version' => 'integer',
    ];

    public function deviceUnit(): BelongsTo
    {
        return $this->belongsTo(DeviceUnit::class, 'device_unit_id', 'device_unit_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PassportVersion::class, 'passport_id', 'passport_id');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(PassportVersion::class, 'passport_id', 'passport_id')
            ->where('status', 'ACTIVE')
            ->latestOfMany('version_number');
    }
}
