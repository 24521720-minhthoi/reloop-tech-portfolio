<?php
namespace App\Services;
use App\Models\{LearningAttempt, LearningReward, User, WalletAccount, WalletEntry};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LearningService
{
    public function day(): string { return now()->timezone('Asia/Ho_Chi_Minh')->toDateString(); }
    private function fail(string $message): never { throw ValidationException::withMessages(['learning' => [$message]]); }
    public function view(LearningAttempt $attempt): array
    {
        $bank = collect(config('learning.questions'))->keyBy('id');
        return $attempt->only(['id','day','score','submitted_at','spun']) + ['answers'=>$attempt->submitted_at ? $attempt->answers : null,'questions' => collect($attempt->questions)->map(function ($id) use ($bank, $attempt) { $question = $bank[$id]; return $attempt->submitted_at ? $question : collect($question)->only(['id','question','options'])->all(); })->values()];
    }
    public function start(User $user): LearningAttempt
    {
        return DB::transaction(function () use ($user) {
            User::whereKey($user->user_id)->lockForUpdate()->firstOrFail();
            return LearningAttempt::firstOrCreate(['user_id' => $user->user_id, 'day' => $this->day()], ['questions' => collect(config('learning.questions'))->shuffle()->take(5)->pluck('id')->all()]);
        }, 3);
    }
    public function submit(User $user, string $id, array $answers): LearningAttempt
    {
        return DB::transaction(function () use ($user, $id, $answers) {
            $attempt = LearningAttempt::whereKey($id)->lockForUpdate()->firstOrFail(); abort_unless($attempt->user_id === $user->user_id, 403);
            if ($attempt->submitted_at) return $attempt;
            if ($attempt->day !== $this->day()) $this->fail('Bài hôm trước đã hết hạn. Hãy mở bài của hôm nay.');
            $bank = collect(config('learning.questions'))->keyBy('id'); $score = 0;
            if (count($answers) !== count($attempt->questions)) $this->fail('Vui lòng trả lời đủ 5 câu.');
            foreach ($attempt->questions as $key) { if (! array_key_exists($key, $answers) || !is_int($answers[$key]) || !array_key_exists($answers[$key], $bank[$key]['options'])) $this->fail('Câu trả lời không hợp lệ.'); if ($answers[$key] === $bank[$key]['answer']) $score++; }
            $attempt->update(['answers' => $answers, 'score' => $score, 'submitted_at' => now()]); return $attempt;
        }, 3);
    }
    public function spin(User $user, string $id): LearningReward
    {
        return DB::transaction(function () use ($user, $id) {
            User::whereKey($user->user_id)->lockForUpdate()->firstOrFail();
            $attempt = LearningAttempt::whereKey($id)->lockForUpdate()->firstOrFail(); abort_unless($attempt->user_id === $user->user_id, 403);
            if ($attempt->spun) return LearningReward::where('attempt_id', $id)->firstOrFail();
            if (!$attempt->submitted_at || $attempt->score < 4 || $attempt->day !== $this->day()) $this->fail('Hoàn thành đúng ít nhất 4/5 câu hôm nay để nhận lượt quay.');
            DB::table('reward_campaign_days')->insertOrIgnore(['day' => $this->day(), 'awarded' => 0, 'spins' => 0]);
            $budget = DB::table('reward_campaign_days')->where('day', $this->day())->lockForUpdate()->first();
            // Preserve advertised odds: do not silently change the prize distribution near the budget cap.
            $largest = collect(config('learning.prizes'))->max('amount');
            if ($budget->awarded + $largest > config('learning.daily_budget')) $this->fail('Ngân sách quà hôm nay đã hết. Không trừ lượt quay; vui lòng xem lại thông báo chương trình.');
            $draw = random_int(1, array_sum(array_column(config('learning.prizes'), 'weight'))); $prize = null;
            foreach (config('learning.prizes') as $option) { $draw -= $option['weight']; if ($draw <= 0) { $prize = $option; break; } }
            $reward = LearningReward::create(['attempt_id' => $id, 'user_id' => $user->user_id, 'kind' => $prize['kind'], 'amount' => $prize['amount'], 'code' => 'PLAY-'.strtoupper(Str::random(16)), 'status' => 'ISSUED', 'expires_at' => now()->addDays(7)]);
            if ($reward->kind === 'WALLET') { $this->credit($reward); $reward->update(['status' => 'CREDITED']); }
            $attempt->update(['spun' => true]);
            DB::table('reward_campaign_days')->where('day', $this->day())->update(['awarded' => $budget->awarded + $reward->amount, 'spins' => $budget->spins + 1]);
            return $reward;
        }, 3);
    }
    private function credit(LearningReward $reward): void
    {
        WalletAccount::firstOrCreate(['user_id' => $reward->user_id], ['balance' => 0]);
        $wallet = WalletAccount::where('user_id', $reward->user_id)->lockForUpdate()->firstOrFail();
        if (WalletEntry::where('learning_reward_id', $reward->id)->exists()) return;
        $wallet->increment('balance', $reward->amount); $wallet->refresh();
        WalletEntry::create(['wallet_account_id' => $wallet->id, 'dispute_id' => null, 'learning_reward_id' => $reward->id, 'amount' => $reward->amount, 'balance_after' => $wallet->balance, 'type' => 'LEARNING_REWARD', 'note' => 'Quà kiến thức ReLoop '.$reward->code]);
    }
    public function redeem(User $user, string $id): LearningReward
    {
        return DB::transaction(function () use ($user, $id) {
            User::whereKey($user->user_id)->lockForUpdate()->firstOrFail();
            $reward = LearningReward::whereKey($id)->lockForUpdate()->firstOrFail(); abort_unless($reward->user_id === $user->user_id, 403);
            if ($reward->status === 'CREDITED') return $reward;
            if ($reward->status !== 'ISSUED' || $reward->expires_at->isPast()) $this->fail('Voucher đã hết hạn, đang dùng cho đơn hàng hoặc đã sử dụng.');
            $this->credit($reward); $reward->update(['status' => 'CREDITED']); return $reward;
        }, 3);
    }
    public function reserve(User $user, string $code, string $orderId, int $subtotal, int $shippingFee): array
    {
        $reward = LearningReward::where('user_id', $user->user_id)->where('code', strtoupper(trim($code)))->lockForUpdate()->first();
        $reason = $this->ineligible($reward, $subtotal, $shippingFee);
        if ($reason) throw ValidationException::withMessages(['reward_code' => [$reason]]);
        $reward->update(['status' => 'USED', 'order_id' => $orderId]); return ['learning_reward_id' => $reward->id, 'shipping_discount' => min((int)$reward->amount, $shippingFee)];
    }

    public function ineligible(?LearningReward $reward, int $subtotal, int $shippingFee): ?string
    {
        if (!$reward) return 'Không tìm thấy mã trong kho voucher của tài khoản này.';
        if ($reward->kind === 'WALLET' || $reward->status === 'CREDITED') return 'Phần thưởng này đã cộng vào Ví ReLoop. Bật dùng số dư ví ở bước thanh toán, không nhập lại như mã voucher.';
        if ($reward->status === 'USED') return 'Voucher đang dùng hoặc đã dùng cho một đơn khác.';
        if ($reward->status !== 'ISSUED' || $reward->expires_at->lte(now())) return 'Voucher đã hết hạn sử dụng.';
        if ($subtotal < config('learning.minimum_order')) return 'Cần tiền hàng từ '.number_format(config('learning.minimum_order'), 0, ',', '.').'đ; chưa tính phí vận chuyển.';
        if ($shippingFee <= 0) return 'Đơn này đã được miễn phí vận chuyển, không cần dùng thêm voucher giao hàng.';
        return null;
    }
    public function restore(string $orderId): void
    {
        // Snapshot on the old order is preserved; its unique voucher FK is cleared before reuse.
        $reward = LearningReward::where('order_id', $orderId)->where('status', 'USED')->lockForUpdate()->first();
        if (!$reward) return;
        \App\Models\Order::whereKey($orderId)->update(['learning_reward_id' => null]);
        $reward->update(['status' => $reward->expires_at->isPast() ? 'EXPIRED' : 'ISSUED', 'order_id' => null]);
    }
}
