<?php

namespace App\Services;

use App\Models\{Order, WalletAccount, WalletEntry};
use Illuminate\Validation\ValidationException;

class WalletCheckoutService
{
    // Called inside checkout's transaction after the buyer has been locked.
    public function debit(Order $order, bool $requested, int $subtotal): int
    {
        if (!$requested) return 0;
        $account = WalletAccount::where('user_id', $order->buyer_id)->lockForUpdate()->first();
        $amount = min((int)($account?->balance ?? 0), $subtotal);
        if (!$account || $amount <= 0) return 0;
        $account->decrement('balance', $amount);
        $account->refresh();
        WalletEntry::create(['wallet_account_id' => $account->id, 'order_id' => $order->order_id,
            'operation_key' => 'checkout:'.$order->order_id, 'direction' => 'DEBIT', 'type' => 'CHECKOUT_DEBIT',
            'amount' => $amount, 'balance_after' => $account->balance, 'note' => 'Dùng số dư thanh toán tiền hàng cho đơn '.$order->order_id]);
        // Store exact per-item allocations for partial returns; preserve every VND.
        $items = $order->items()->orderBy('order_item_id')->get();
        $remaining = $amount;
        foreach ($items as $item) {
            $price = (int)($item->unit_price ?? $item->price_at_purchase);
            $share = min($price, $remaining, (int)floor(($price / $subtotal) * $amount));
            $item->wallet_applied = $share;
            $remaining -= $share;
        }
        foreach ($items as $item) {
            $extra = min($remaining, (int)($item->unit_price ?? $item->price_at_purchase) - $item->wallet_applied);
            $item->wallet_applied += $extra; $remaining -= $extra; $item->save();
        }
        return $amount;
    }

    // Caller locks the order/case and owns the DB transaction. Safe to retry.
    public function refund(Order $order, string $operation, ?int $requested = null): void
    {
        if (!(int)$order->wallet_applied) return;
        $account = WalletAccount::where('user_id', $order->buyer_id)->lockForUpdate()->firstOrFail();
        $key = 'wallet-refund:'.$operation;
        if (WalletEntry::where('operation_key', $key)->exists()) return;
        $credited = (int)WalletEntry::where('order_id', $order->order_id)->where('type', 'CHECKOUT_REFUND')->sum('amount');
        $remaining = max(0, (int)$order->wallet_applied - $credited);
        $amount = $requested ?? $remaining;
        if ($amount < 0 || $amount > $remaining) throw ValidationException::withMessages(['wallet' => ['Số dư hoàn vượt phần Ví ReLoop đã dùng cho đơn.']]);
        if ($amount === 0) return;
        $account->increment('balance', $amount); $account->refresh();
        WalletEntry::create(['wallet_account_id' => $account->id, 'order_id' => $order->order_id,
            'operation_key' => $key, 'direction' => 'CREDIT', 'type' => 'CHECKOUT_REFUND',
            'amount' => $amount, 'balance_after' => $account->balance, 'note' => 'Hoàn số dư Ví ReLoop của đơn '.$order->order_id]);
    }
}
