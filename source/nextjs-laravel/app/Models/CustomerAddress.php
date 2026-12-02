<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CustomerAddress extends Model
{
    use HasUuids;

    protected $primaryKey = 'address_id';
    protected $fillable = ['user_id', 'label', 'name', 'phone', 'province', 'ward', 'address', 'province_id', 'ward_id', 'district_id', 'ward_code', 'is_default'];
    protected $hidden = ['user_id'];
    protected $casts = ['is_default' => 'boolean', 'province_id' => 'integer', 'district_id' => 'integer'];
}
