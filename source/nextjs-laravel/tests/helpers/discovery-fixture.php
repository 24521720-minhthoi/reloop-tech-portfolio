<?php
// Create and remove only tagged discovery test accounts/devices; never seed/reset existing data.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) throw new RuntimeException('Local/testing only.');
$file = base_path('storage/logs/discovery-fixture.json');
if (($argv[1] ?? '') === 'create') {
    if (is_file($file)) throw new RuntimeException('Clean previous discovery fixture first.');
    $record = Illuminate\Support\Facades\DB::transaction(function () {
        $suffix = bin2hex(random_bytes(8)); $password = bin2hex(random_bytes(16)); $users = []; $devices = []; $listings = [];
        foreach (['buyer' => 'BUYER', 'admin' => 'ADMIN'] as $name => $role) {
            $user = App\Models\User::create(['full_name' => 'Checkout test '.$name, 'email' => 'discovery-'.$name.'-'.$suffix.'@example.invalid', 'password_hash' => Illuminate\Support\Facades\Hash::make($password), 'status' => 'ACTIVE']);
            App\Models\UserRole::create(['user_id' => $user->user_id, 'role_id' => App\Models\Role::where('role_code', $role)->firstOrFail()->role_id]);
            $users[$name] = ['user_id' => $user->user_id, 'email' => $user->email];
        }
        foreach (['qr', 'cod'] as $name) {
            $device = App\Models\DeviceUnit::create(['model_id' => App\Models\ProductModel::firstOrFail()->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'AVAILABLE']); $devices[] = $device->device_unit_id;
            App\Models\DeviceIdentifier::create(['device_unit_id' => $device->device_unit_id, 'serial_number' => 'RLT-DISCOVERY-'.$suffix.'-'.$name]);
            $passport = App\Models\DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
            $version = App\Models\PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A', 'origin' => 'DISCOVERY_TEST']]);
            $listing = App\Models\Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'Checkout test iPhone '.$suffix.' '.$name, 'price' => $name==='qr'?8900000:9400000, 'status' => 'ACTIVE']); $listings[$name] = $listing->listing_id;
        }
        $answers = array_column(config('learning.questions'), 'answer', 'id');
        $old = App\Models\LearningAttempt::create(['user_id'=>$users['buyer']['user_id'],'day'=>now()->timezone('Asia/Ho_Chi_Minh')->subDay()->toDateString(),'questions'=>array_slice(array_keys($answers),0,5),'score'=>5,'submitted_at'=>now()->subDay(),'spun'=>true]);
        $voucher = App\Models\LearningReward::create(['attempt_id'=>$old->id,'user_id'=>$users['buyer']['user_id'],'kind'=>'SHIPPING','amount'=>5000,'code'=>'PLAY-TEST-'.strtoupper($suffix),'status'=>'ISSUED','expires_at'=>now()->addDays(7)]);
        $rewardCode = $voucher->code;
        return compact('suffix', 'password', 'users', 'devices', 'listings', 'answers', 'rewardCode');
    });
    file_put_contents($file, json_encode($record)); echo "Created isolated discovery fixture.\n"; exit;
}
if (($argv[1] ?? '') !== 'cleanup') throw new RuntimeException('Unknown action');
if (!is_file($file)) exit;
$record = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
foreach ($record['users'] as $name => $user) if ($user['email'] !== 'discovery-'.$name.'-'.$record['suffix'].'@example.invalid' || !App\Models\User::whereKey($user['user_id'])->where('email', $user['email'])->exists()) throw new RuntimeException('Unexpected identity');
foreach ($record['devices'] as $id) if (!App\Models\DeviceIdentifier::where('device_unit_id', $id)->where('serial_number', 'like', 'RLT-DISCOVERY-'.$record['suffix'].'-%')->exists()) throw new RuntimeException('Unexpected device');
Illuminate\Support\Facades\DB::transaction(function () use ($record) {
    App\Models\NewsletterSubscription::where('email',$record['users']['buyer']['email'])->delete();
    $ids = App\Models\Order::where('buyer_id', $record['users']['buyer']['user_id'])->pluck('order_id');
    App\Models\Order::whereIn('order_id',$ids)->update(['learning_reward_id'=>null]);
    App\Models\LearningReward::where('user_id',$record['users']['buyer']['user_id'])->update(['order_id'=>null]);
    App\Models\WalletEntry::whereHas('dispute',fn($q)=>$q->where('user_id',$record['users']['buyer']['user_id']))->delete();
    $walletIds=App\Models\WalletAccount::where('user_id',$record['users']['buyer']['user_id'])->pluck('id');
    App\Models\WalletEntry::whereIn('wallet_account_id',$walletIds)->delete();
    App\Models\WalletAccount::whereIn('id',$walletIds)->delete();
    App\Models\LearningReward::where('user_id',$record['users']['buyer']['user_id'])->delete();
    App\Models\LearningAttempt::where('user_id',$record['users']['buyer']['user_id'])->delete();
    $conversations=App\Models\AdviceConversation::where('user_id',$record['users']['buyer']['user_id'])->pluck('id');
    App\Models\AdviceMessage::whereIn('conversation_id',$conversations)->delete();
    App\Models\AdviceConversation::whereIn('id',$conversations)->delete();
    App\Models\ExpertArticle::where('author_id',$record['users']['admin']['user_id'])->delete();
    App\Models\PaymentCallback::whereHas('transaction.payment', fn ($q) => $q->whereIn('order_id', $ids))->delete();
    App\Models\PaymentTransaction::whereHas('payment', fn ($q) => $q->whereIn('order_id', $ids))->delete();
    App\Models\Payment::whereIn('order_id', $ids)->delete(); App\Models\OrderFulfillment::whereIn('order_id', $ids)->delete(); App\Models\OrderCancellation::whereIn('order_id', $ids)->delete();
    App\Models\Reservation::whereIn('order_id', $ids)->delete(); App\Models\OrderItem::whereIn('order_id', $ids)->delete(); App\Models\Order::whereIn('order_id', $ids)->delete();
    App\Models\Cart::whereIn('user_id', array_column($record['users'], 'user_id'))->delete(); App\Models\DeviceUnit::whereIn('device_unit_id', $record['devices'])->delete();
    foreach ($record['users'] as $user) { $actor = App\Models\User::findOrFail($user['user_id']); $actor->tokens()->delete(); $actor->userRoles()->delete(); $actor->delete(); }
});
unlink($file); echo "Removed isolated discovery fixture.\n";
