<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestResult extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'test_results';
    protected $primaryKey = 'result_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'inspection_id',
        'component_name',
        'pass_status',
        'note',
    ];

    protected $casts = [
        'pass_status' => 'boolean',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }
}
