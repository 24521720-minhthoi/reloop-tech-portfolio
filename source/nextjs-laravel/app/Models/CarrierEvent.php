<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CarrierEvent extends Model {
    protected $guarded=[];
    protected $casts=['occurred_at'=>'datetime','applied'=>'boolean'];
}
