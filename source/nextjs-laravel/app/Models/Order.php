<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'orders';
    protected $primaryKey = 'order_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'buyer_id',
        'total_amount',
        'status',
        'snapshot_data',
        'shipping_address', 'contact_email', 'customer_note', 'shipping_method',
        'subtotal', 'shipping_fee', 'payment_method', 'payment_expires_at',
        'checkout_key', 'checkout_hash', 'confirmation_sent_at', 'receipt_sent_at', 'email_status',
        'learning_reward_id', 'shipping_discount',
        'wallet_applied',
    ];

    protected $casts = [
        'total_amount' => 'decimal:0',
        'snapshot_data' => 'array',
        'shipping_address' => 'array',
        'subtotal' => 'decimal:0',
        'shipping_fee' => 'decimal:0',
        'payment_expires_at' => 'datetime',
        'confirmation_sent_at' => 'datetime',
        'receipt_sent_at' => 'datetime',
    ];
    protected $hidden = ['checkout_key', 'checkout_hash'];
    protected $appends = ['cancellation_mode'];

    public function cancellation(): HasOne { return $this->hasOne(OrderCancellation::class, 'order_id', 'order_id'); }
    public function walletEntries(): HasMany { return $this->hasMany(WalletEntry::class, 'order_id', 'order_id'); }
    public function getCancellationModeAttribute(): ?string { return \App\Services\OrderCancellationService::mode($this); }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id', 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id', 'order_id');
    }

    public function reservations(): HasMany { return $this->hasMany(Reservation::class, 'order_id', 'order_id'); }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id', 'order_id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id', 'order_id')->latestOfMany();
    }

    public function fulfillment(): HasOne
    {
        return $this->hasOne(OrderFulfillment::class, 'order_id', 'order_id');
    }
}
