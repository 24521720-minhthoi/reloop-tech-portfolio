<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Inspection extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inspections';
    protected $primaryKey = 'inspection_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'request_id',
        'inspector_id',
        'status',
    ];

    public function tradeInRequest(): BelongsTo
    {
        return $this->belongsTo(TradeInRequest::class, 'request_id', 'request_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id', 'user_id');
    }

    public function testResults(): HasMany
    {
        return $this->hasMany(TestResult::class, 'inspection_id', 'inspection_id');
    }

    public function gradeAssessments(): HasMany
    {
        return $this->hasMany(GradeAssessment::class, 'inspection_id', 'inspection_id');
    }

    public function valuations(): HasMany
    {
        return $this->hasMany(Valuation::class, 'inspection_id', 'inspection_id');
    }

    public function latestValuation(): HasOne
    {
        return $this->hasOne(Valuation::class, 'inspection_id', 'inspection_id')->latestOfMany('revision_number');
    }
}
