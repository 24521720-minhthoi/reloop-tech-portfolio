<?php
namespace App\Models;
use Illuminate\Database\Eloquent\{Model,Concerns\HasUuids};
class NewsletterSubscription extends Model {use HasUuids;protected $guarded=[];protected $hidden=['confirmation_hash','unsubscribe_hash'];protected $casts=['topics'=>'array','pending_topics'=>'array','confirmation_expires_at'=>'datetime','last_requested_at'=>'datetime','confirmed_at'=>'datetime','unsubscribed_at'=>'datetime','welcome_sent_at'=>'datetime','consented_at'=>'datetime'];}
