<?php

namespace Tests\Feature;

use App\Models\{DevicePassport, DeviceUnit, LearningAttempt, LearningReward, Listing, Order, PassportVersion, ProductModel, User, WalletAccount, WalletEntry};
use App\Services\OrderReturnService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoucherWalletCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\CompletesCustomerRefunds;
    private User $buyer;
    private int $sequence = 0;
    protected function setUp(): void
    {
        parent::setUp(); $this->seed(InitMasterDataSeeder::class); Mail::fake();
        $this->buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail(); Sanctum::actingAs($this->buyer);
    }
    private function listing(int $price = 600000): Listing
    {
        $unit = DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id, 'ownership_status'=>'COMPANY', 'physical_status'=>'AVAILABLE']);
        $passport = DevicePassport::create(['device_unit_id'=>$unit->device_unit_id, 'current_version'=>1, 'status'=>'VERIFIED']);
        $version = PassportVersion::create(['passport_id'=>$passport->passport_id, 'version_number'=>1, 'snapshot_data'=>['grade_code'=>'GRADE_A']]);
        $listing = Listing::create(['device_unit_id'=>$unit->device_unit_id, 'passport_version_id'=>$version->version_id, 'title'=>'Voucher wallet fixture', 'price'=>$price, 'status'=>'ACTIVE']);
        $this->postJson('/api/buyer/cart/add', ['listing_id'=>$listing->listing_id])->assertOk();
        return $listing;
    }
    private function reward(string $kind = 'SHIPPING', int $amount = 50000, string $status = 'ISSUED'): LearningReward
    {
        $attempt = LearningAttempt::create(['user_id'=>$this->buyer->user_id, 'day'=>now()->subDays(++$this->sequence)->toDateString(), 'questions'=>[], 'spun'=>true]);
        return LearningReward::create(['user_id'=>$this->buyer->user_id, 'attempt_id'=>$attempt->id, 'kind'=>$kind, 'amount'=>$amount, 'status'=>$status, 'code'=>'PLAY-'.strtoupper(Str::random(16)), 'expires_at'=>now()->addDays(7)]);
    }
    private function credit(int $amount): void
    {
        $account = WalletAccount::create(['user_id'=>$this->buyer->user_id, 'balance'=>$amount]);
        WalletEntry::create(['wallet_account_id'=>$account->id, 'amount'=>$amount, 'balance_after'=>$amount, 'type'=>'LEARNING_REWARD', 'note'=>'Isolated test opening credit']);
    }
    private function input(array $listings, array $extra = []): array
    {
        return array_replace($this->checkoutDetails(), ['listing_ids'=>array_map(fn ($l)=>$l->listing_id, $listings)], $extra);
    }
    private function preview(array $input)
    {
        return $this->postJson('/api/buyer/checkout/benefits', $input);
    }
    private function balance(): int { return (int)WalletAccount::where('user_id', $this->buyer->user_id)->value('balance'); }
    private function pay(array $order): void
    {
        $payment = $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertCreated()->json('data');
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/sandbox-payment', ['transaction_id'=>$payment['transaction_id']])->assertOk();
    }

    public function test_preview_caps_shipping_discount_stacks_wallet_and_never_consumes_rewards(): void
    {
        $listing=$this->listing(); $reward=$this->reward(); $this->credit(10000);
        $input=$this->input([$listing], ['reward_code'=>$reward->code, 'use_wallet'=>true]);
        $this->preview($input)->assertOk()->assertJsonPath('data.subtotal',600000)->assertJsonPath('data.shipping_discount',30000)
            ->assertJsonPath('data.wallet_applied',10000)->assertJsonPath('data.total_amount',590000)->assertJsonPath('data.vouchers.0.eligible',true);
        $this->assertSame('ISSUED',$reward->fresh()->status); $this->assertSame(10000,$this->balance());
        $this->assertDatabaseCount('orders',0); $this->assertDatabaseCount('reservations',0);
    }

    public function test_credited_wallet_prize_is_explained_instead_of_treated_as_a_shipping_voucher(): void
    {
        $listing=$this->listing(); $reward=$this->reward('WALLET',10000,'CREDITED'); $this->credit(10000);
        $response=$this->preview($this->input([$listing], ['reward_code'=>$reward->code]))->assertOk()->assertJsonPath('data.shipping_discount',0);
        $this->assertStringContainsString('Ví ReLoop',$response->json('data.selected_error'));
        $this->preview($this->input([$listing], ['use_wallet'=>true]))->assertOk()->assertJsonPath('data.wallet_applied',10000)->assertJsonPath('data.total_amount',620000);
    }

    public function test_unusable_vouchers_have_reasons_and_manual_foreign_codes_do_not_leak(): void
    {
        $listing=$this->listing(400000); $reward=$this->reward(); $expired=$this->reward(); $expired->update(['expires_at'=>now()->subSecond()]);
        $response=$this->preview($this->input([$listing]))->assertOk();
        foreach ($response->json('data.vouchers') as $voucher) { $this->assertFalse($voucher['eligible']); $this->assertNotEmpty($voucher['reason']); }
        $this->preview($this->input([$listing], ['reward_code'=>'PLAY-UNKNOWN']))->assertOk()->assertJsonPath('data.shipping_discount',0);
        $this->postJson('/api/buyer/checkout',$this->input([$listing],['reward_code'=>$expired->code]))->assertUnprocessable();
        $this->assertSame('ACTIVE',$listing->fresh()->status); $this->assertDatabaseCount('orders',0);
    }

    public function test_checkout_stacks_rewards_once_and_unpaid_cancellation_restores_both_once(): void
    {
        $listing=$this->listing(); $reward=$this->reward(); $this->credit(10000);
        $input=$this->input([$listing], ['use_wallet'=>true,'reward_code'=>$reward->code,'expected_total'=>590000,'expected_wallet_applied'=>10000]);
        $order=$this->postJson('/api/buyer/checkout',$input)->assertCreated()->assertJsonPath('data.total_amount','590000')->assertJsonPath('data.wallet_applied',10000)->json('data');
        $this->postJson('/api/buyer/checkout',$input)->assertCreated()->assertJsonPath('data.order_id',$order['order_id']);
        $this->assertSame(0,$this->balance()); $this->assertSame(1,WalletEntry::where('type','CHECKOUT_DEBIT')->count());
        $this->postJson('/api/buyer/learning/rewards/'.$reward->id.'/redeem')->assertUnprocessable();
        for ($i=0;$i<2;$i++) $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        $this->assertSame(10000,$this->balance()); $this->assertSame('ISSUED',$reward->fresh()->status);
        $this->assertSame(1,WalletEntry::where('type','CHECKOUT_REFUND')->count());
        $this->assertDatabaseHas('order_items',['order_id'=>$order['order_id'],'wallet_applied'=>10000,'price_at_purchase'=>600000]);
    }

    public function test_changed_wallet_balance_or_price_cannot_silently_increase_the_confirmed_charge(): void
    {
        $listing=$this->listing(); $reward=$this->reward(); $this->credit(10000);
        $input=$this->input([$listing],['use_wallet'=>true,'reward_code'=>$reward->code,'expected_total'=>590000,'expected_wallet_applied'=>10000]);
        WalletAccount::where('user_id',$this->buyer->user_id)->update(['balance'=>5000]);
        $this->postJson('/api/buyer/checkout',$input)->assertUnprocessable()->assertJsonValidationErrors('benefits');
        $this->assertSame(5000,$this->balance()); $this->assertSame('ISSUED',$reward->fresh()->status); $this->assertDatabaseCount('orders',0); $this->assertDatabaseCount('reservations',0);
        WalletAccount::where('user_id',$this->buyer->user_id)->update(['balance'=>10000]); $listing->update(['price'=>650000]);
        $this->postJson('/api/buyer/checkout',$input)->assertUnprocessable(); $this->assertSame(10000,$this->balance()); $this->assertSame('ACTIVE',$listing->fresh()->status);
    }

    public function test_expiry_and_cod_cancellation_return_wallet_credit_without_duplicate_refunds(): void
    {
        $listing=$this->listing(); $this->credit(10000);
        $order=$this->postJson('/api/buyer/checkout',$this->input([$listing],['use_wallet'=>true]))->assertCreated()->json('data');
        $this->travel(11)->minutes();
        for ($i=0;$i<2;$i++) $this->getJson('/api/buyer/orders/'.$order['order_id'])->assertOk()->assertJsonPath('data.status','EXPIRED');
        $this->assertSame(10000,$this->balance());
        $listing=$this->listing();
        $cod=$this->postJson('/api/buyer/checkout',$this->input([$listing],['use_wallet'=>true,'payment_method'=>'COD']))->assertCreated()->assertJsonPath('data.status','CONFIRMED')->json('data');
        $this->assertSame(0,$this->balance());
        $this->postJson('/api/buyer/orders/'.$cod['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        $this->assertSame(10000,$this->balance());
    }

    public function test_sepay_compares_net_payable_after_voucher_and_wallet(): void
    {
        config(['sepay.enabled'=>true,'sepay.mode'=>'live','sepay.live_checkout'=>true,'sepay.api_key'=>'test-receiver', 'checkout.bank_bin'=>'970423','checkout.bank_name'=>'TPBank','checkout.bank_account'=>'1234567890','checkout.bank_account_name'=>'TEST RECIPIENT']);
        $listing=$this->listing(); $reward=$this->reward(); $this->credit(10000);
        $order=$this->postJson('/api/buyer/checkout',$this->input([$listing],['use_wallet'=>true,'reward_code'=>$reward->code,'payment_method'=>'BANKING']))->assertCreated()->json('data');
        $payment=$this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertCreated()->assertJsonPath('data.amount',590000)->json('data');
        $data=['id'=>10001,'gateway'=>'TPBank','accountNumber'=>'1234567890','transferType'=>'in','transferAmount'=>630000,'code'=>$payment['transfer_reference'],'referenceCode'=>'NET-AMOUNT-TEST'];
        $this->withHeader('Authorization','Apikey test-receiver')->postJson('/api/payments/sepay/webhook',$data)->assertOk()->assertJsonPath('status','AMOUNT_MISMATCH');
        $data['id']++;$data['transferAmount']=590000;
        $this->withHeader('Authorization','Apikey test-receiver')->postJson('/api/payments/sepay/webhook',$data)->assertOk()->assertJsonPath('status','APPLIED');
        $this->assertSame('SOLD',$listing->fresh()->status);
    }

    public function test_fully_wallet_paid_order_needs_no_bank_transfer_and_refunds_to_wallet(): void
    {
        config(['checkout.shipping.STANDARD.fee'=>0]); $listing=$this->listing(); $this->credit(1000000);
        $order=$this->postJson('/api/buyer/checkout',$this->input([$listing],['use_wallet'=>true,'payment_method'=>'COD']))->assertCreated()
            ->assertJsonPath('data.payment_method','WALLET')->assertJsonPath('data.status','PAID')->assertJsonPath('data.total_amount','0')->json('data');
        $this->assertSame(400000,$this->balance()); $this->assertSame('SOLD',$listing->fresh()->status);
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertUnprocessable();
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/cancellation/review',['decision'=>'APPROVE','note'=>'Verified wallet-only cancellation.'])->assertOk();
        $body=['note'=>'Refund to original ReLoop wallet only.','confirmed'=>true];
        $this->completeCustomerRefund('cancellation',$order['order_id'])->assertOk();
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/cancellation/refund',$body)->assertUnprocessable();
        $this->assertSame(1000000,$this->balance());
    }

    public function test_partial_returns_refund_each_items_wallet_share_and_cash_separately(): void
    {
        $first=$this->listing(600000);$second=$this->listing(400000);$this->credit(100000);
        $order=$this->postJson('/api/buyer/checkout',$this->input([$first,$second],['use_wallet'=>true]))->assertCreated()->json('data');$this->pay($order);
        \App\Models\OrderFulfillment::create(['order_id'=>$order['order_id'],'status'=>'DELIVERED','events'=>[]]);
        $returns=app(OrderReturnService::class);
        foreach ([[$first,540000,60000],[$second,360000,40000]] as [$listing,$cash,$wallet]) {
            $case=$returns->create($this->buyer->user_id,['order_id'=>$order['order_id'],'listing_id'=>$listing->listing_id,'reason'=>'OTHER','description'=>'Isolated test of split refund','requested_resolution'=>'REFUND_ONLY'],[]);
            $this->assertSame($cash,(int)$case->refund_amount);$this->assertSame($wallet,(int)$case->wallet_refund_amount);
            $returns->review($case->return_id,'REFUND_ONLY','Verified split refund.');
            $this->completeCustomerRefund('return',$case->return_id,'TEST-REFUND-'.$case->return_id)->assertOk();
        }
        $this->assertSame(100000,$this->balance());$this->assertSame(2,WalletEntry::where('type','CHECKOUT_REFUND')->count());
    }

    public function test_preview_requires_buyer_owned_cart_and_never_accepts_client_supplied_discount(): void
    {
        $listing=$this->listing();$input=$this->input([$listing]);
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$this->preview($input)->assertForbidden();
        Sanctum::actingAs($this->buyer);$this->postJson('/api/buyer/cart/remove',['listing_id'=>$listing->listing_id])->assertOk();
        $this->preview($input)->assertUnprocessable();
    }
}
