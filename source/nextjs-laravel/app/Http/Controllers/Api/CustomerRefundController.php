<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CustomerRefundService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerRefundController extends Controller
{
    private function response(array $data) { return $this->successResponse($data)->header('Cache-Control','private, no-store'); }
    public function show(Request $r, string $kind, string $id, CustomerRefundService $s) { return $this->response($s->view($r->user(),$kind,$id)); }
    public function save(Request $r, string $kind, string $id, CustomerRefundService $s)
    {
        $data=$r->validate(['expected_version'=>'required|integer|min:0','confirmed'=>'required|accepted','bank_bin'=>['required','string',Rule::in(array_map('strval',array_keys(config('payouts.banks'))))],
            'account_number'=>['required','string','regex:/^[0-9]{6,19}$/'],'account_name'=>['required','string','min:3','max:100','regex:/^[\p{L} ]+$/u']]);
        $data['account_name']=mb_strtoupper(trim(preg_replace('/\s+/u',' ',$data['account_name'])));
        return $this->response($s->save($r->user(),$kind,$id,$data));
    }
    public function prepare(Request $r, string $kind, string $id, CustomerRefundService $s)
    {
        return $this->response($s->prepare($r->user(),$kind,$id,$r->validate(['cash_amount'=>'required|integer|min:0','wallet_amount'=>'required|integer|min:0','details_version'=>'required|integer|min:0','confirmed'=>'required|accepted'])));
    }
    public function complete(Request $r, string $kind, string $id, CustomerRefundService $s)
    {
        return $this->response($s->complete($r->user(),$kind,$id,$r->validate(['preparation_token'=>'required|uuid','bank_reference'=>'nullable|string|max:120','note'=>'required|string|min:10|max:1000','confirmed'=>'required|accepted'])));
    }
    public function reopen(Request $r, string $kind, string $id, CustomerRefundService $s)
    {
        return $this->response($s->reopen($r->user(),$kind,$id,$r->validate(['preparation_token'=>'required|uuid','note'=>'required|string|min:10|max:1000','confirmed_no_transfer'=>'required|accepted'])));
    }
}
