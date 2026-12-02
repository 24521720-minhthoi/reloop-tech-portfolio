<?php
// Local-only, explicitly tagged fixtures for the real WebSocket browser check.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment(['local', 'testing'])) throw new RuntimeException('Realtime fixtures are restricted to local/testing environments.');
$file = base_path('storage/logs/realtime-fixture.json');
$action = $argv[1] ?? '';

if ($action === 'create') {
    if (is_file($file)) throw new RuntimeException('Clean up the preceding realtime fixture first.');
    $result = Illuminate\Support\Facades\DB::transaction(function () {
        $suffix = bin2hex(random_bytes(8)); $password = bin2hex(random_bytes(16)); $users = [];
        foreach (['buyer' => 'BUYER', 'inspector' => 'INSPECTOR', 'stranger' => 'BUYER', 'admin' => 'ADMIN'] as $name => $roleCode) {
            $user = App\Models\User::create(['full_name' => 'Realtime test '.$name, 'email' => 'realtime-'.$name.'-'.$suffix.'@example.invalid', 'password_hash' => Illuminate\Support\Facades\Hash::make($password), 'status' => 'ACTIVE']);
            App\Models\UserRole::create(['user_id' => $user->user_id, 'role_id' => App\Models\Role::where('role_code', $roleCode)->firstOrFail()->role_id]);
            $users[$name] = ['user_id' => $user->user_id, 'email' => $user->email, 'roles' => [$roleCode]];
        }
        $trade = App\Models\TradeInRequest::create(['user_id' => $users['buyer']['user_id'], 'model_id' => App\Models\ProductModel::firstOrFail()->model_id, 'status' => 'RECEIVED', 'logistics_status' => 'WAREHOUSE_RECEIVED', 'preliminary_price' => 8000000, 'tracking_code' => 'RLT-WS-'.strtoupper($suffix)]);
        return ['request_id' => $trade->request_id, 'users' => $users, 'password' => $password];
    });
    file_put_contents($file, json_encode($result)); echo "Created isolated realtime fixture.\n"; exit;
}
if (! is_file($file)) { if ($action === 'cleanup') exit; throw new RuntimeException('Realtime fixture is missing.'); }
$fixture = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
foreach ($fixture['users'] as $name => $user) {
    if (! preg_match('/^realtime-(buyer|inspector|stranger|admin)-[a-f0-9]+@example\.invalid$/', $user['email'])) throw new RuntimeException('Unexpected fixture identity.');
    if (! App\Models\User::whereKey($user['user_id'])->where('email', $user['email'])->exists()) throw new RuntimeException('Fixture identity does not match the database.');
}
$trade = App\Models\TradeInRequest::whereKey($fixture['request_id'])->where('user_id', $fixture['users']['buyer']['user_id'])->firstOrFail();
if ($action === 'close') {
    $trade->update(['status' => 'PAID_OUT']);
    App\Services\SupportRealtime::emit(new App\Events\InspectionChatMessageSent($trade->request_id));
    echo "Closed only the tagged realtime fixture.\n"; exit;
}
if ($action !== 'cleanup') throw new RuntimeException('Unknown fixture action.');
Illuminate\Support\Facades\DB::transaction(function () use ($trade, $fixture) {
    $cases = App\Models\Dispute::where('request_id', $trade->request_id)->where('user_id', $fixture['users']['buyer']['user_id'])->get();
    foreach ($cases as $case) {
        foreach ($case->messages()->get() as $message) App\Services\SupportMedia::discard($message->attachments);
        App\Services\SupportMedia::discard($case->evidence);
        App\Models\WalletEntry::where('dispute_id', $case->dispute_id)->delete();
        App\Models\CompensationVoucher::where('dispute_id', $case->dispute_id)->delete();
        $case->messages()->delete();
        Illuminate\Support\Facades\DB::table('dispute_participants')->where('dispute_id', $case->dispute_id)->delete();
        $case->delete();
    }
    $messages = App\Models\InspectionChatMessage::where('request_id', $trade->request_id)->get();
    foreach ($messages as $message) App\Services\SupportMedia::discard($message->attachments);
    App\Models\InspectionChatMessage::where('request_id', $trade->request_id)->delete();
    Illuminate\Support\Facades\DB::table('inspection_chat_presence')->where('request_id', $trade->request_id)->delete();
    $inspectionIds = $trade->inspections()->pluck('inspection_id');
    foreach (App\Models\InspectionMedia::whereIn('inspection_id', $inspectionIds)->get() as $media) App\Services\SupportMedia::discard($media->attachments);
    App\Models\InspectionMedia::whereIn('inspection_id', $inspectionIds)->delete();
    $trade->inspections()->delete(); $trade->trackings()->delete(); $trade->delete();
    foreach ($fixture['users'] as $record) {
        $user = App\Models\User::whereKey($record['user_id'])->where('email', $record['email'])->firstOrFail();
        $user->tokens()->delete(); $user->userRoles()->delete(); $user->delete();
    }
});
unlink($file); echo "Removed isolated realtime fixture and its files/tokens.\n";
