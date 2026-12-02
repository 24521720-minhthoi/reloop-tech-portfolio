<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CompensationVoucher extends Model
{
    use HasUuids;
    protected $primaryKey = 'voucher_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['expires_at' => 'datetime', 'redeemed_at' => 'datetime'];
}
