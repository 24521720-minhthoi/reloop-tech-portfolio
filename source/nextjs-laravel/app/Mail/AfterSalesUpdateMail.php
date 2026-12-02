<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;

class AfterSalesUpdateMail extends Mailable
{
    public function __construct(public string $heading, public string $messageText, public string $path) {}
    public function build() { return $this->subject('ReLoop · '.$this->heading)->view('emails.after-sales')->with(['link'=>rtrim(config('checkout.frontend_url', 'http://localhost:3000'), '/').$this->path]); }
}
