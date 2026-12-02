<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Valuation extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'valuations';
    protected $primaryKey = 'valuation_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'inspection_id',
        'final_price',
        'expired_at',
        'status',
        'request_id', 'revision_number', 'previous_valuation_id', 'issued_by', 'issuer_name', 'revision_reason',
    ];

    protected $casts = [
        'final_price' => 'decimal:0',
        'expired_at' => 'datetime',
        'revision_number' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Valuation $quote) {
            $inspection = Inspection::findOrFail($quote->inspection_id);
            $quote->request_id = $inspection->request_id;
            $quote->revision_number ??= ((int) static::where('request_id', $quote->request_id)->max('revision_number')) + 1;
            $quote->issued_by ??= $inspection->inspector_id;
            $quote->issuer_name ??= User::find($quote->issued_by)?->full_name;
            $quote->revision_reason ??= 'Báo giá sau kiểm định.';
        });
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(QuoteDecision::class, 'valuation_id', 'valuation_id');
    }

    public function acquisition(): HasOne
    {
        return $this->hasOne(Acquisition::class, 'valuation_id', 'valuation_id');
    }
}
