<?php
namespace App\Services;
use App\Models\NewsletterSubscription;
use App\Mail\JournalSubscriptionMail;
use Illuminate\Support\Facades\{DB,Log,Mail};
use Illuminate\Validation\ValidationException;
class NewsletterService {
    private function url(string $action,string $token):string{return rtrim(config('checkout.frontend_url'),'/').'/newsletter/'.$action.'?token='.$token;}
    public function subscribe(string $email,array $topics):bool {
        $token=bin2hex(random_bytes(32));
        $row=DB::transaction(function()use($email,$topics,$token){
            NewsletterSubscription::firstOrCreate(['email'=>mb_strtolower(trim($email))]);
            $row=NewsletterSubscription::where('email',mb_strtolower(trim($email)))->lockForUpdate()->firstOrFail();
            if($row->last_requested_at&&$row->last_requested_at->gt(now()->subMinute()))return null;
            $row->update(['pending_topics'=>$topics,'confirmation_hash'=>hash('sha256',$token),'confirmation_expires_at'=>now()->addDay(),'last_requested_at'=>now(),'consented_at'=>now(),'consent_version'=>'journal-v1']);return $row;
        },3);
        if(!$row)return true;
        try {Mail::to($row->email)->send(new JournalSubscriptionMail($this->url('confirm',$token),false,$topics));return true;}
        catch(\Throwable $e){NewsletterSubscription::whereKey($row->id)->where('confirmation_hash',hash('sha256',$token))->update(['last_requested_at'=>null]);Log::warning('Journal confirmation mail failed',['subscription_id'=>$row->id,'exception_class'=>get_class($e)]);return false;}
    }
    public function confirm(string $token):void {
        DB::transaction(function()use($token){
            $row=NewsletterSubscription::where('confirmation_hash',hash('sha256',$token))->lockForUpdate()->first();
            if(!$row||!$row->confirmation_expires_at||$row->confirmation_expires_at->isPast())throw ValidationException::withMessages(['token'=>['Liên kết xác nhận không hợp lệ hoặc đã hết hạn. Hãy đăng ký lại để nhận thư mới.']]);
            if($row->status!=='ACTIVE'||$row->pending_topics!==null)$row->update(['status'=>'ACTIVE','topics'=>$row->pending_topics??$row->topics??[],'pending_topics'=>null,'confirmed_at'=>$row->confirmed_at??now(),'unsubscribed_at'=>null,'welcome_sent_at'=>null]);
            if(!$row->welcome_sent_at){$unsubscribe=bin2hex(random_bytes(32));$row->update(['unsubscribe_hash'=>hash('sha256',$unsubscribe)]);try{Mail::to($row->email)->send(new JournalSubscriptionMail($this->url('unsubscribe',$unsubscribe),true,$row->topics??[]));$row->update(['welcome_sent_at'=>now()]);}catch(\Throwable $e){Log::warning('Journal welcome mail failed',['subscription_id'=>$row->id]);}}
        },3);
    }
    public function unsubscribe(string $token):void {
        DB::transaction(function()use($token){$row=NewsletterSubscription::where('unsubscribe_hash',hash('sha256',$token))->lockForUpdate()->first();if(!$row)throw ValidationException::withMessages(['token'=>['Liên kết hủy đăng ký không hợp lệ.']]);$row->update(['status'=>'UNSUBSCRIBED','unsubscribed_at'=>$row->unsubscribed_at??now(),'confirmation_hash'=>null,'confirmation_expires_at'=>null,'pending_topics'=>null]);},3);
    }
}
