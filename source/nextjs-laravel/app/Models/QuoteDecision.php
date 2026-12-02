<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteDecision extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quote_decisions';
    protected $primaryKey = 'decision_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'valuation_id',
        'user_decision',
        'rejection_reason',
        'audit_note',
        'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
    ];

    public function valuation(): BelongsTo
    {
        return $this->belongsTo(Valuation::class, 'valuation_id', 'valuation_id');
    }
}
