<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use HasFactory;

    protected $table = 'brands';
    protected $primaryKey = 'brand_id';

    protected $fillable = [
        'name',
    ];

    public function productModels(): HasMany
    {
        return $this->hasMany(ProductModel::class, 'brand_id', 'brand_id');
    }
}
