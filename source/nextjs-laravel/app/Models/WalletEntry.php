<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class WalletEntry extends Model
{
    use HasUuids;
    protected $primaryKey = 'entry_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    public function dispute() { return $this->belongsTo(Dispute::class, 'dispute_id', 'dispute_id'); }
}
