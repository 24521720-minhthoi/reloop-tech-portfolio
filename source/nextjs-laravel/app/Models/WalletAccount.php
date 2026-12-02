<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WalletAccount extends Model { protected $guarded = []; protected $casts = ['balance' => 'integer']; }
