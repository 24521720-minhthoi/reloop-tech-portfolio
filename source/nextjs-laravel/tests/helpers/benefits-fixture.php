<?php
// Coupons and credit belong only to the isolated checkout test identity.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment(['local','testing'])) throw new RuntimeException('Local/testing only');
$path = base_path('storage/logs/checkout-fixture.json'); if (!is_file($path)) exit;
$record = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); $buyer = $record['users']['buyer'];
if ($buyer['email'] !== 'checkout-buyer-'.$record['suffix'].'@example.invalid' || !App\Models\User::whereKey($buyer['user_id'])->where('email',$buyer['email'])->exists()) throw new RuntimeException('Unexpected identity');
if (($argv[1] ?? '') === 'create') {
    $rewards = Illuminate\Support\Facades\DB::transaction(function () use ($buyer, $record) {
        $result = [];
        foreach (['large'=>['SHIPPING',50000,'ISSUED'],'expired'=>['SHIPPING',15000,'ISSUED'],'wallet'=>['WALLET',10000,'CREDITED']] as $name=>$prize) {
            $attempt = App\Models\LearningAttempt::create(['user_id'=>$buyer['user_id'],'day'=>now()->subDays(count($result)+1)->toDateString(),'questions'=>[],'spun'=>true]);
            $reward = App\Models\LearningReward::create(['attempt_id'=>$attempt->id,'user_id'=>$buyer['user_id'],'kind'=>$prize[0],'amount'=>$prize[1],'status'=>$prize[2],'code'=>'PLAY-TEST-'.strtoupper($record['suffix']).'-'.strtoupper($name),'expires_at'=>$name==='expired'?now()->subHour():now()->addDays(7)]);
            $result[$name] = ['id'=>$reward->id,'code'=>$reward->code];
        }
        $wallet = App\Models\WalletAccount::create(['user_id'=>$buyer['user_id'],'balance'=>10000]);
        App\Models\WalletEntry::create(['wallet_account_id'=>$wallet->id,'learning_reward_id'=>$result['wallet']['id'],'type'=>'LEARNING_REWARD','amount'=>10000,'balance_after'=>10000,'note'=>'Tagged browser fixture learning credit']);
        return $result;
    });
    $record['rewards'] = $rewards; file_put_contents($path,json_encode($record)); echo "Created isolated voucher and wallet fixtures.\n";
} elseif (($argv[1] ?? '') === 'cleanup') {
    Illuminate\Support\Facades\DB::transaction(function () use ($buyer) {
        $account = App\Models\WalletAccount::where('user_id',$buyer['user_id'])->first();
        if ($account) { App\Models\WalletEntry::where('wallet_account_id',$account->id)->delete(); $account->delete(); }
        App\Models\Order::where('buyer_id',$buyer['user_id'])->update(['learning_reward_id'=>null]);
        App\Models\LearningReward::where('user_id',$buyer['user_id'])->delete(); App\Models\LearningAttempt::where('user_id',$buyer['user_id'])->delete();
    });
    echo "Removed isolated voucher and wallet fixtures.\n";
} else throw new RuntimeException('Unknown action');
