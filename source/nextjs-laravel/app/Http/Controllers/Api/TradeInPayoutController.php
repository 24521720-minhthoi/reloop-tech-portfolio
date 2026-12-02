<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TradeInPayoutService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TradeInPayoutController extends Controller
{
    public function banks() { return $this->successResponse(array_values(config('payouts.banks'))); }
    public function show(Request $r,string $id,TradeInPayoutService $s) { return $this->successResponse($s->seller($r->user(),$id)); }
    public function save(Request $r,string $id,TradeInPayoutService $s)
    {
        $data=$r->validate(['expected_version'=>'required|integer|min:0','bank_bin'=>['required','string',Rule::in(array_map('strval',array_keys(config('payouts.banks'))))],
            'account_number'=>['required','string','regex:/^[0-9]{6,19}$/'],
            'account_name'=>['required','string','min:3','max:100','regex:/^[\p{L} ]+$/u'],'confirmed'=>'required|accepted']);
        $data['account_name']=mb_strtoupper(trim(preg_replace('/\s+/u',' ',$data['account_name'])));
        return $this->successResponse($s->save($r->user(),$id,$data),'Đã lưu tài khoản nhận tiền do bạn xác nhận.');
    }
    public function detail(Request $r,string $id,TradeInPayoutService $s) { return $this->successResponse($s->admin($r->user(),$id)); }
    public function prepare(Request $r,string $id,TradeInPayoutService $s)
    {
        $data=$r->validate(['details_version'=>'required|integer|min:1','amount'=>'required|integer|min:1','confirmed'=>'required|accepted']);
        return $this->successResponse($s->prepare($r->user(),$id,$data));
    }
    public function cancel(Request $r,string $id,TradeInPayoutService $s)
    {
        $data=$r->validate(['preparation_token'=>'required|uuid','note'=>'required|string|min:10|max:700','confirmed_no_transfer'=>'required|accepted']);
        return $this->successResponse($s->cancelPreparation($r->user(),$id,$data));
    }
}
