<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CatalogImportRow extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $casts = ['raw_data' => 'array', 'normalized_data' => 'array', 'issues' => 'array'];
    public function offer() { return $this->belongsTo(CatalogSourceOffer::class, 'offer_id'); }
}
