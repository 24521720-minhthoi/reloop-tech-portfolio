<?php
namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;

class OrderUpdateMail extends Mailable
{
    public function __construct(public Order $order, public bool $paid = false) {}

    public function build(): static
    {
        return $this->subject(($this->paid ? 'Đã nhận thanh toán' : 'Xác nhận đặt hàng').' · ReLoop #'.strtoupper(substr($this->order->order_id, 0, 8)))
            ->view('emails.order-update', ['orderUrl' => rtrim(config('checkout.frontend_url'), '/').'/orders/'.$this->order->order_id]);
    }
}
