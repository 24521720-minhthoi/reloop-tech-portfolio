<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LifecycleCycle extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'lifecycle_cycles';
    protected $primaryKey = 'cycle_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'device_unit_id',
        'cycle_number',
        'current_stage',
        'status',
        'snapshot_data',
    ];

    protected $casts = [
        'cycle_number' => 'integer',
        'snapshot_data' => 'array',
    ];

    public function deviceUnit(): BelongsTo
    {
        return $this->belongsTo(DeviceUnit::class, 'device_unit_id', 'device_unit_id');
    }
}
