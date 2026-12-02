<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InspectionMedia extends Model
{
    protected $table = 'inspection_media';
    protected $guarded = [];
    protected $casts = ['attachments' => 'array'];
}
