<?php
// Isolated local fixtures for browser cancellation tests; no existing accounts/orders are changed.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) throw new RuntimeException('Cancellation fixtures are local/testing only.');
// This setting exists only in this CLI process; the running store keeps SePay Live unchanged.
config(['checkout.sandbox'=>true, 'sepay.enabled'=>false]);
$file = base_path('storage/logs/cancellation-fixture.json'); $action = $argv[1] ?? '';
if ($action === 'create') {
    if (is_file($file)) throw new RuntimeException('Clean the previous cancellation fixture first.');
    $record = Illuminate\Support\Facades\DB::transaction(function () {
        $suffix = bin2hex(random_bytes(8)); $password = bin2hex(random_bytes(16)); $users = []; $orders = []; $devices = [];
        foreach (['buyer' => 'BUYER', 'admin' => 'ADMIN'] as $name => $role) {
            $user = App\Models\User::create(['full_name' => 'Cancellation test '.$name, 'email' => 'cancellation-'.$name.'-'.$suffix.'@example.invalid', 'password_hash' => Illuminate\Support\Facades\Hash::make($password), 'status' => 'ACTIVE']);
            App\Models\UserRole::create(['user_id' => $user->user_id, 'role_id' => App\Models\Role::where('role_code', $role)->firstOrFail()->role_id]);
            $users[$name] = ['user_id' => $user->user_id, 'email' => $user->email];
        }
        $repo = app(App\Repositories\Contracts\OrderRepositoryInterface::class);
        foreach (['unpaid', 'paid', 'shipped'] as $index => $name) {
            $device = App\Models\DeviceUnit::create(['model_id' => App\Models\ProductModel::firstOrFail()->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'AVAILABLE']);
            $devices[] = $device->device_unit_id;
            App\Models\DeviceIdentifier::create(['device_unit_id' => $device->device_unit_id, 'serial_number' => 'RLT-CANCEL-'.$suffix.'-'.$index]);
            $passport = App\Models\DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
            $version = App\Models\PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A', 'origin' => 'CANCELLATION_TEST']]);
            $listing = App\Models\Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'Cancellation test device '.$name, 'price' => 8900000, 'status' => 'ACTIVE']);
            $order = $repo->createOrder($users['buyer']['user_id'], [$listing->listing_id], 8900000);
            $transaction = $repo->createPaymentTransaction($order->order_id);
            if ($name !== 'unpaid') $repo->processPaymentCallback(['transaction_code' => $transaction['transaction_code'], 'status' => 'SUCCESS']);
            if ($name === 'shipped') App\Models\OrderFulfillment::create(['order_id' => $order->order_id, 'status' => 'SHIPPED', 'carrier' => 'Isolated test carrier', 'tracking_code' => 'TEST-CANCEL-'.$suffix, 'events' => []]);
            $orders[$name] = ['order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'transaction_code' => $transaction['transaction_code']];
        }
        return compact('suffix', 'password', 'users', 'orders', 'devices');
    });
    file_put_contents($file, json_encode($record)); echo "Created isolated cancellation fixture.\n"; exit;
}
if (!in_array($action, ['cleanup','late-payment'])) throw new RuntimeException('Unknown cancellation fixture action.');
if (! is_file($file)) exit;
$record = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
foreach ($record['users'] as $name => $user) {
    if ($user['email'] !== 'cancellation-'.$name.'-'.$record['suffix'].'@example.invalid' || !App\Models\User::whereKey($user['user_id'])->where('email', $user['email'])->exists()) throw new RuntimeException('Unexpected fixture identity.');
}
foreach ($record['devices'] as $id) if (!App\Models\DeviceIdentifier::where('device_unit_id', $id)->where('serial_number', 'like', 'RLT-CANCEL-'.$record['suffix'].'-%')->exists()) throw new RuntimeException('Unexpected fixture device.');
if ($action === 'late-payment') {
    $o=App\Models\Order::whereKey($record['orders']['unpaid']['order_id'])->where('buyer_id',$record['users']['buyer']['user_id'])->firstOrFail();
    $t=App\Models\PaymentTransaction::where('transaction_code',$record['orders']['unpaid']['transaction_code'])->whereHas('payment',fn($q)=>$q->where('order_id',$o->order_id))->firstOrFail();
    if ($t->provider==='BANKING') throw new RuntimeException('Never synthesize a bank callback.');
    app(App\Repositories\Contracts\OrderRepositoryInterface::class)->processPaymentCallback(['transaction_code'=>$t->transaction_code,'status'=>'SUCCESS','idempotency_key'=>'TEST-LATE-'.$record['suffix']]);
    echo "Applied synthetic late-payment callback only to the tagged cancellation fixture.\n"; exit;
}
Illuminate\Support\Facades\DB::transaction(function () use ($record) {
    $ids = array_column($record['orders'], 'order_id');
    if (App\Models\Order::whereIn('order_id', $ids)->where('buyer_id', $record['users']['buyer']['user_id'])->count() !== count($ids)) throw new RuntimeException('Unexpected fixture order.');
    App\Models\PaymentCallback::whereHas('transaction.payment', fn ($q) => $q->whereIn('order_id', $ids))->delete();
    App\Models\PaymentTransaction::whereHas('payment', fn ($q) => $q->whereIn('order_id', $ids))->delete();
    App\Models\Payment::whereIn('order_id', $ids)->delete();
    App\Models\OrderFulfillment::whereIn('order_id', $ids)->delete();
    App\Models\OrderCancellation::whereIn('order_id', $ids)->delete();
    App\Models\Reservation::whereIn('order_id', $ids)->delete();
    App\Models\OrderItem::whereIn('order_id', $ids)->delete();
    App\Models\Order::whereIn('order_id', $ids)->delete();
    App\Models\Cart::whereIn('user_id', array_column($record['users'], 'user_id'))->delete();
    App\Models\DeviceUnit::whereIn('device_unit_id', $record['devices'])->delete();
    foreach ($record['users'] as $user) {
        $actor = App\Models\User::whereKey($user['user_id'])->firstOrFail();
        $actor->tokens()->delete(); $actor->userRoles()->delete(); $actor->delete();
    }
});
unlink($file); echo "Removed only cancellation fixture accounts, devices, orders and payments.\n";
