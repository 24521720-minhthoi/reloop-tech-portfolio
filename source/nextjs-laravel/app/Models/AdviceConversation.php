<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model, Concerns\HasUuids};
class AdviceConversation extends Model { use HasUuids; protected $guarded = []; public function messages() { return $this->hasMany(AdviceMessage::class, 'conversation_id'); } public function user() { return $this->belongsTo(User::class, 'user_id', 'user_id'); } public function listing() { return $this->belongsTo(Listing::class, 'listing_id', 'listing_id'); } }
