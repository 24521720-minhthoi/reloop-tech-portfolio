<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,Concerns\HasUuids};
class ShippingQuote extends Model {
    use HasUuids;
    protected $guarded=[];
    protected $casts=['details'=>'array','expires_at'=>'datetime'];
}
