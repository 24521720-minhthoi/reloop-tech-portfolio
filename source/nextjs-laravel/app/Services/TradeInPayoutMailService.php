<?php

namespace App\Services;

use App\Mail\TradeInPayoutMail;
use App\Models\Payout;
use Illuminate\Support\Facades\{DB, Log, Mail};

class TradeInPayoutMailService
{
    public function send(string $id, bool $paid = false): void
    {
        try {
            DB::transaction(function () use ($id,$paid) {
                $payout=Payout::with('acquisition.valuation.inspection.tradeInRequest.user','acquisition.valuation.inspection.tradeInRequest.productModel')->whereKey($id)->lockForUpdate()->firstOrFail();
                $field=$paid ? 'receipt_sent_at' : 'notification_sent_at';
                if ($payout->$field || ($paid && $payout->status !== 'PAID_OUT')) return;
                Mail::to($payout->acquisition->valuation->inspection->tradeInRequest->user->email)->send(new TradeInPayoutMail($payout,$paid));
                $payout->update([$field=>now(),'email_status'=>in_array(config('mail.default'),['array','log']) ? 'PREVIEW' : 'SENT']);
            });
        } catch (\Throwable $error) {
            Payout::whereKey($id)->update(['email_status'=>'FAILED']);
            Log::warning('Trade-in payout email could not be sent.',['payout_id'=>$id,'exception_class'=>get_class($error)]);
        }
    }
}
