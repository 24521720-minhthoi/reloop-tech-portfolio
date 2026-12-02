<?php
namespace App\Services;

use App\Mail\OrderUpdateMail;
use App\Models\Order;
use Illuminate\Support\Facades\{DB, Log, Mail};

class OrderMailService
{
    public function send(string $id, bool $paid = false): void
    {
        try {
            DB::transaction(function () use ($id, $paid) {
                $order = Order::with('items')->whereKey($id)->lockForUpdate()->firstOrFail();
                $column = $paid ? 'receipt_sent_at' : 'confirmation_sent_at';
                if (! $order->contact_email || $order->$column) return;
                Mail::to($order->contact_email)->send(new OrderUpdateMail($order, $paid));
                $transport = config('mail.default');
                // log/array transport is deliberately not described as delivery to a mailbox.
                $order->update([$column => now(), 'email_status' => in_array($transport, ['log', 'array']) ? 'PREVIEW' : 'SENT']);
            });
        } catch (\Throwable $exception) {
            Order::whereKey($id)->update(['email_status' => 'FAILED']);
            Log::warning('Order email could not be sent.', ['order_id' => $id, 'exception_class' => get_class($exception)]);
        }
    }
}
