<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,Concerns\HasUuids,MassPrunable};
class AssistantThread extends Model {
    use HasUuids,MassPrunable;
    protected $guarded=[];
    protected $hidden=['guest_hash'];
    protected $casts=['expires_at'=>'datetime'];
    public function messages(){return $this->hasMany(AssistantMessage::class,'thread_id');}
    public function prunable(){return static::where('expires_at','<',now());}
}
