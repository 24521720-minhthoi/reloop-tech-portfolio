<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductModel extends Model
{
    use HasFactory;

    protected $table = 'product_models';
    protected $primaryKey = 'model_id';

    protected $fillable = [
        'category_id',
        'brand_id',
        'model_name',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id', 'brand_id');
    }

    public function specifications(): HasMany
    {
        return $this->hasMany(Specification::class, 'model_id', 'model_id');
    }

    public function deviceUnits(): HasMany
    {
        return $this->hasMany(DeviceUnit::class, 'model_id', 'model_id');
    }

    public function tradeInRequests(): HasMany
    {
        return $this->hasMany(TradeInRequest::class, 'model_id', 'model_id');
    }
}
