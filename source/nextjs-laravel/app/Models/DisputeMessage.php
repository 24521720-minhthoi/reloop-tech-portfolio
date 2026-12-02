<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DisputeMessage extends Model
{
    protected $guarded = [];
    protected $casts = ['attachments' => 'array'];
    public function sender() { return $this->belongsTo(User::class, 'sender_id', 'user_id'); }
}
