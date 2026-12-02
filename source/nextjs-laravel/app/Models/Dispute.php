<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class Dispute extends Model
{
    use HasUuids;
    protected $primaryKey = 'dispute_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['evidence' => 'array'];
    public function customer() { return $this->belongsTo(User::class, 'user_id', 'user_id'); }
    public function inspection() { return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id'); }
    public function tradeIn() { return $this->belongsTo(TradeInRequest::class, 'request_id', 'request_id'); }
    public function order() { return $this->belongsTo(Order::class, 'order_id', 'order_id'); }
    public function listing() { return $this->belongsTo(Listing::class, 'listing_id', 'listing_id'); }
    public function participants() { return $this->belongsToMany(User::class, 'dispute_participants', 'dispute_id', 'user_id'); }
    public function messages() { return $this->hasMany(DisputeMessage::class, 'dispute_id', 'dispute_id'); }
    public function voucher() { return $this->hasOne(CompensationVoucher::class, 'dispute_id', 'dispute_id'); }
}
