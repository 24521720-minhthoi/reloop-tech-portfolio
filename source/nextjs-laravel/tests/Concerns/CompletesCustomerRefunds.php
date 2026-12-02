<?php
namespace Tests\Concerns;

use App\Models\{User,OrderReturn,OrderCancellation};
use Laravel\Sanctum\Sanctum;

trait CompletesCustomerRefunds
{
    private function completeCustomerRefund(string $kind, string $id, string $reference = 'REFUND-TEST')
    {
        $case=$kind==='return'?OrderReturn::findOrFail($id):OrderCancellation::where('order_id',$id)->firstOrFail();
        $base='/api/refunds/'.$kind.'/'.$id;
        Sanctum::actingAs(User::findOrFail($case->user_id));
        $data=$this->getJson($base)->assertOk()->json('data');
        if (!$data['refund']) {
            Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
            return $this->postJson($base.'/complete',['preparation_token'=>(string)\Illuminate\Support\Str::uuid(),'bank_reference'=>$reference,'note'=>'Verified completed bank transfer in isolated test.','confirmed'=>true]);
        }
        if ($data['refund']['status']==='COMPLETED') {
            Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
            return $this->postJson('/api/admin/orders/'.$case->order_id.'/cancellation/refund',['refund_reference'=>$reference,'note'=>'Old endpoint cannot duplicate a completed refund.','confirmed'=>true]);
        }
        if ($data['refund']['cash_amount']>0) $data=$this->putJson($base.'/beneficiary',['bank_bin'=>'970436','account_number'=>'123456789012','account_name'=>'NGUYEN VAN TEST','expected_version'=>$data['refund']['details_version'],'confirmed'=>true])->assertOk()->json('data');
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
        $r=$data['refund'];
        $data=$this->postJson($base.'/prepare',['cash_amount'=>$r['cash_amount'],'wallet_amount'=>$r['wallet_amount'],'details_version'=>$r['details_version'],'confirmed'=>true])->assertOk()->json('data');
        return $this->postJson($base.'/complete',['preparation_token'=>$data['preparation_token'],'bank_reference'=>$reference,'note'=>'Verified completed bank transfer in isolated test.','confirmed'=>true]);
    }
}
