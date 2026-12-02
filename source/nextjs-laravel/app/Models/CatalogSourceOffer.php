<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CatalogSourceOffer extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $casts = ['payload' => 'array', 'issues' => 'array', 'needs_review' => 'boolean', 'ram_gb' => 'decimal:4', 'storage_gb' => 'decimal:4'];
}
