<?php
// A tagged TEST audit row for browser moderation checks; no webhook or payment is executed.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment(['local', 'testing'])) throw new RuntimeException('Local/testing only.');
$path = base_path('storage/logs/checkout-fixture.json');
if (!is_file($path)) exit;
$record = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$reference = 'TEST-UI-'.$record['suffix'];
$admin = $record['users']['admin'];
if ($admin['email'] !== 'checkout-admin-'.$record['suffix'].'@example.invalid' || !App\Models\User::whereKey($admin['user_id'])->where('email', $admin['email'])->exists()) throw new RuntimeException('Unexpected fixture');
if (($argv[1] ?? '') === 'create') {
    Illuminate\Support\Facades\DB::table('sepay_webhook_events')->insert([
        'mode'=>'test', 'sepay_id'=>'99'.random_int(100000000,999999999), 'fingerprint'=>hash('sha256',$reference),
        'status'=>'AMOUNT_MISMATCH', 'transfer_type'=>'in', 'amount'=>1, 'gateway'=>'TEST',
        'account_last_four'=>'0000', 'reference'=>$reference, 'created_at'=>now(), 'updated_at'=>now(),
    ]);
    echo "Created tagged Test mode audit fixture.\n";
} elseif (($argv[1] ?? '') === 'cleanup') {
    Illuminate\Support\Facades\DB::table('sepay_webhook_events')->where('mode','test')->where('reference',$reference)->where('fingerprint',hash('sha256',$reference))->delete();
    echo "Removed tagged Test mode audit fixture.\n";
} else throw new RuntimeException('Unknown action');
