<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentTransaction extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'payment_transactions';
    protected $primaryKey = 'transaction_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'payment_id',
        'transaction_code',
        'provider',
        'amount',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:0',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'payment_id');
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(PaymentCallback::class, 'transaction_id', 'transaction_id');
    }
}
