<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model, Concerns\HasUuids};
class LearningReward extends Model { use HasUuids; protected $guarded = []; protected $casts = ['expires_at' => 'datetime']; }
