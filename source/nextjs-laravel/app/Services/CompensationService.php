<?php
namespace App\Services;

use App\Models\{CompensationVoucher, Dispute, User, WalletAccount, WalletEntry};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompensationService
{
    public function credit(Dispute $case, int $amount, string $type, string $note, ?string $voucherId = null): WalletEntry
    {
        // Caller locks the dispute/voucher; account lock serializes independent credits.
        WalletAccount::firstOrCreate(['user_id' => $case->user_id], ['balance' => 0]);
        $account = WalletAccount::where('user_id', $case->user_id)->lockForUpdate()->firstOrFail();
        if (WalletEntry::where('dispute_id', $case->dispute_id)->exists()) throw ValidationException::withMessages(['compensation' => ['Hồ sơ này đã được ghi nhận bồi thường vào ví.']]);
        $account->increment('balance', $amount); $account->refresh();
        return WalletEntry::create(['wallet_account_id' => $account->id, 'dispute_id' => $case->dispute_id, 'voucher_id' => $voucherId, 'amount' => $amount, 'balance_after' => $account->balance, 'type' => $type, 'note' => $note]);
    }
    public function redeem(User $user, string $code): WalletEntry
    {
        return DB::transaction(function () use ($user, $code) {
            $voucher = CompensationVoucher::where('user_id', $user->user_id)->where('code', strtoupper(trim($code)))->lockForUpdate()->firstOrFail();
            if ($voucher->status !== 'ISSUED' || $voucher->expires_at->isPast()) throw ValidationException::withMessages(['voucher' => ['Voucher đã sử dụng hoặc đã hết hạn.']]);
            $case = Dispute::findOrFail($voucher->dispute_id);
            $entry = $this->credit($case, (int) $voucher->amount, 'VOUCHER_REDEEMED', 'Quy đổi voucher '.$voucher->code, $voucher->voucher_id);
            $voucher->update(['status' => 'REDEEMED', 'redeemed_at' => now()]);
            return $entry;
        }, 3);
    }
}
