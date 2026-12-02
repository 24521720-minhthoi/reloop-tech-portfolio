<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'payouts';
    protected $primaryKey = 'payout_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'acquisition_id',
        'amount',
        'status',
        'payment_reference',
        'paid_at',
        'approved_by',
        'beneficiary', 'details_version', 'preparation_token', 'prepared_at', 'prepared_by', 'device_unit_id',
        'notification_sent_at', 'receipt_sent_at', 'email_status',
    ];

    protected $casts = [
        'amount' => 'decimal:0',
        'beneficiary' => 'encrypted:array', 'prepared_at' => 'datetime', 'paid_at' => 'datetime',
        'notification_sent_at' => 'datetime', 'receipt_sent_at' => 'datetime',
    ];
    protected $hidden = ['beneficiary', 'preparation_token'];

    public function acquisition(): BelongsTo
    {
        return $this->belongsTo(Acquisition::class, 'acquisition_id', 'acquisition_id');
    }
}
