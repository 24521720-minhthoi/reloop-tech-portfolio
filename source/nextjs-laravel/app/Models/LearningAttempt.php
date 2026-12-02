<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model, Concerns\HasUuids};
class LearningAttempt extends Model { use HasUuids; protected $guarded = []; protected $casts = ['questions' => 'array', 'answers' => 'array', 'submitted_at' => 'datetime', 'spun' => 'boolean']; }
