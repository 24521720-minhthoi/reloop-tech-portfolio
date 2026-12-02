<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model, Concerns\HasUuids};
class ExpertArticle extends Model { use HasUuids; protected $guarded = []; protected $casts = ['sources' => 'array', 'tags'=>'array','published' => 'boolean','featured'=>'boolean','views_count'=>'integer']; }
