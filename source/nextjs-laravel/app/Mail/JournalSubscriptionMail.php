<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class JournalSubscriptionMail extends Mailable {
    public function __construct(public string $actionUrl,public bool $confirmed=false,public array $topics=[]){}
    public function build():static {return $this->subject($this->confirmed?'Chào mừng bạn đến ReLoop Journal':'Xác nhận đăng ký ReLoop Journal')->view('emails.journal-subscription',['sections'=>config('journal.sections')]);}
}
