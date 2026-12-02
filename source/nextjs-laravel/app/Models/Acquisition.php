<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Acquisition extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'acquisitions';
    protected $primaryKey = 'acquisition_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'valuation_id',
        'acquired_at',
        'status',
    ];

    protected $casts = [
        'acquired_at' => 'datetime',
    ];

    public function valuation(): BelongsTo
    {
        return $this->belongsTo(Valuation::class, 'valuation_id', 'valuation_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'acquisition_id', 'acquisition_id');
    }

    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class, 'acquisition_id', 'acquisition_id')->latestOfMany();
    }
}
