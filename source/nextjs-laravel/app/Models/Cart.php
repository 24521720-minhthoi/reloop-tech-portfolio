<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'carts';
    protected $primaryKey = 'cart_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
    ];

    protected $appends = [
        'expires_at',
        'sticky_bottom_bar',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class, 'cart_id', 'cart_id');
    }

    public function getExpiresAtAttribute(): ?string
    {
        $listingIds = $this->items->pluck('listing_id')->filter()->all();
        if (empty($listingIds)) {
            return null;
        }

        $activeReservation = Reservation::whereIn('listing_id', $listingIds)
            ->where('buyer_id', $this->user_id)
            ->where('status', 'ACTIVE')
            ->where('expires_at', '>', now())
            ->orderBy('expires_at', 'asc')
            ->first();

        return $activeReservation?->expires_at?->toIso8601String();
    }

    public function getStickyBottomBarAttribute(): array
    {
        $items = $this->items ?? collect();
        $totalPrice = $items->sum(fn ($i) => (float) ($i->listing?->price ?? 0));
        $expiresAtStr = $this->expires_at;
        $expiresAt = $expiresAtStr ? \Carbon\Carbon::parse($expiresAtStr) : null;
        $countdown = $expiresAt ? max(0, (int) now()->diffInSeconds($expiresAt, false)) : 0;

        return [
            'item_count' => $items->count(),
            'total_price' => (float) $totalPrice,
            'formatted_total_price' => number_format((float) $totalPrice, 0, ',', '.') . ' đ',
            'can_checkout' => $items->count() > 0,
            'expires_at' => $expiresAtStr,
            'reservation_countdown_seconds' => $countdown,
            'has_active_reservation' => $countdown > 0,
        ];
    }
}
