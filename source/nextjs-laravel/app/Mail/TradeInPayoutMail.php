<?php

namespace App\Mail;

use App\Models\Payout;
use Illuminate\Mail\Mailable;

class TradeInPayoutMail extends Mailable
{
    public function __construct(public Payout $payout, public bool $paid = false) {}
    public function build(): static
    {
        $trade = $this->payout->acquisition->valuation->inspection->tradeInRequest;
        $details = $this->payout->beneficiary;
        return $this->subject(($this->paid ? 'Đã đối soát chi trả thu mua' : 'Xác nhận bán thiết bị').' · ReLoop')
            ->view('emails.trade-in-payout', ['trade'=>$trade, 'requestUrl'=>rtrim(config('checkout.frontend_url'),'/').'/trade-in/requests/'.$trade->request_id,
                'bankSummary'=>$details ? $details['bank_name'].' · ****'.substr($details['account_number'],-4) : null]);
    }
}
