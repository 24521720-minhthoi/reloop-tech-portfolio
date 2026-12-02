<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class ProductReview extends Model
{
    use HasUuids;
    protected $primaryKey = 'review_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['media' => 'array', 'rating' => 'integer'];
    public function user() { return $this->belongsTo(User::class, 'user_id', 'user_id'); }
    public function item() { return $this->belongsTo(OrderItem::class, 'order_item_id', 'order_item_id'); }
    public function listing() { return $this->belongsTo(Listing::class, 'listing_id', 'listing_id'); }
}
