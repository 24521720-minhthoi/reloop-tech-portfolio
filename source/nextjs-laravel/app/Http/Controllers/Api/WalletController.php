<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{CompensationVoucher, WalletAccount, WalletEntry};
use App\Services\CompensationService;
use Illuminate\Http\Request;
class WalletController extends Controller
{
    public function index(Request $request)
    {
        $account = WalletAccount::where('user_id', $request->user()->user_id)->first();
        return $this->successResponse(['balance' => $account?->balance ?? 0, 'currency' => 'VND',
            'entries' => $account ? WalletEntry::with('dispute:dispute_id,case_code')->where('wallet_account_id', $account->id)->latest()->limit(100)->get()->map(fn ($e) => $e->only(['entry_id', 'amount', 'balance_after', 'type', 'note', 'created_at', 'direction', 'order_id']) + ['case_code' => $e->dispute?->case_code]) : [],
            'learning_rewards' => \App\Models\LearningReward::where('user_id',$request->user()->user_id)->latest()->limit(100)->get(),
            'vouchers' => CompensationVoucher::where('user_id', $request->user()->user_id)->latest()->get(['voucher_id', 'code', 'amount', 'status', 'expires_at', 'redeemed_at'])]);
    }
    public function redeem(Request $request, CompensationService $service)
    {
        $data = $request->validate(['code' => 'required|string|max:40']);
        return $this->successResponse($service->redeem($request->user(), $data['code'])->only(['entry_id', 'amount', 'balance_after']), 'Đã quy đổi voucher vào số dư ReLoop.');
    }
}
