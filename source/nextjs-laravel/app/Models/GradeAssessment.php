<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeAssessment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'grade_assessments';
    protected $primaryKey = 'assessment_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'inspection_id',
        'policy_id',
        'grade_code',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(GradingPolicy::class, 'policy_id', 'policy_id');
    }
}
