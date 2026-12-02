<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Specification extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'specifications';
    protected $primaryKey = 'spec_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'model_id',
        'ram_gb',
        'storage_gb',
        'color',
    ];

    protected $casts = [
        'ram_gb' => 'integer',
        'storage_gb' => 'integer',
    ];

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class, 'model_id', 'model_id');
    }
}
