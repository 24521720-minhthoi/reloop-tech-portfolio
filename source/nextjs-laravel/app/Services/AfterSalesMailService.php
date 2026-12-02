<?php
namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\{Cache, DB, Mail};

class AfterSalesMailService
{
    public function notify(string $key, Order $order, string $title, string $message, string $path): void
    {
        DB::table('after_sales_notifications')->insertOrIgnore(['event_key'=>$key, 'order_id'=>$order->order_id, 'title'=>$title, 'message'=>$message, 'path'=>$path, 'created_at'=>now(), 'updated_at'=>now()]);
        DB::afterCommit(fn () => $this->send($key));
    }
    public function send(string $key): void
    {
        $lock = Cache::lock('after-sales-mail:'.hash('sha256', $key), 60);
        if (!$lock->get()) return;
        try {
            $n = DB::table('after_sales_notifications')->where('event_key', $key)->first();
            if (!$n || in_array($n->status, ['SENT','PREVIEW','NO_EMAIL'])) return;
            $email = Order::find($n->order_id)?->contact_email;
            if (!$email) { DB::table('after_sales_notifications')->where('id', $n->id)->update(['status'=>'NO_EMAIL']); return; }
            Mail::to($email)->send(new \App\Mail\AfterSalesUpdateMail($n->title, $n->message, $n->path));
            DB::table('after_sales_notifications')->where('id', $n->id)->update(['status'=>in_array(config('mail.default'), ['log','array']) ? 'PREVIEW' : 'SENT', 'updated_at'=>now()]);
        } catch (\Throwable $e) {
            DB::table('after_sales_notifications')->where('event_key', $key)->update(['status'=>'FAILED', 'updated_at'=>now()]);
        } finally { $lock->release(); }
    }
}
