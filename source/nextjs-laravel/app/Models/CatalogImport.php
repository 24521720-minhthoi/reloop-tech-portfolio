<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CatalogImport extends Model
{
    use HasUuids;
    protected $guarded = [];
    protected $casts = ['summary' => 'array', 'committed_at' => 'datetime'];
    public function rows() { return $this->hasMany(CatalogImportRow::class, 'import_id'); }
}
