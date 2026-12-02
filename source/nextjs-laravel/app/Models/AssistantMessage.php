<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssistantMessage extends Model {
    protected $guarded=[];
    protected $casts=['payload'=>'array','helpful'=>'boolean'];
}
