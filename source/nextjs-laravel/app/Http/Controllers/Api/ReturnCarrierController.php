<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Services\{CarrierShippingService,ReturnCarrierService};
use Illuminate\Http\Request;

class ReturnCarrierController extends Controller
{
    private function subject(Request $r,string $id): OrderReturn
    {
        $c=OrderReturn::findOrFail($id); abort_unless($r->user()->hasRole('ADMIN')||$r->user()->user_id===$c->user_id,403); return $c;
    }
    public function show(Request $r,string $id,CarrierShippingService $carrier,ReturnCarrierService $service)
    {
        $c=$this->subject($r,$id);
        return $this->successResponse(['connection'=>$carrier->options(),'address'=>$c->carrier_pickup_address,'version'=>$c->address_version,'editable'=>$service->editable($c),
            'shipments'=>$c->carrierShipments()->orderByDesc('attempt')->get()->map(fn($s)=>$carrier->present($s)), 'fee_policy'=>'ReLoop chịu cước gửi trả được duyệt. COD bằng 0; không trừ cước GHN staging vào tiền hoàn.']);
    }
    public function address(Request $r,string $id,ReturnCarrierService $service)
    {
        $data=$r->validate(['expected_version'=>'required|integer|min:0','confirmed'=>'required|accepted','address'=>'required|array:name,phone,address,province,ward,province_id,ward_id',
            'address.name'=>'required|string|min:2|max:100','address.phone'=>['required','regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/'],'address.address'=>'required|string|min:5|max:350',
            'address.province'=>'required|string|max:120','address.ward'=>'required|string|max:120','address.province_id'=>'required|integer|min:1','address.ward_id'=>'required|integer|min:1']);
        $service->address($r->user(),$this->subject($r,$id),$data); return $this->successResponse(['saved'=>true]);
    }
    public function quote(Request $r,string $id,ReturnCarrierService $service,CarrierShippingService $carrier)
    {
        $data=$r->validate(['weight_g'=>'required|integer|min:100|max:19999','length_cm'=>'required|integer|min:1|max:150','width_cm'=>'required|integer|min:1|max:150','height_cm'=>'required|integer|min:1|max:150']);
        return $this->successResponse($carrier->quoteView($service->quote($this->subject($r,$id),$data)));
    }
    public function create(Request $r,string $id,ReturnCarrierService $service,CarrierShippingService $carrier)
    {
        $data=$r->validate(['shipping_quote_id'=>'required|uuid','expected_fee'=>'required|integer|min:0','confirmed'=>'required|accepted']);
        return $this->successResponse($carrier->present($service->create($r->user(),$this->subject($r,$id),$data)));
    }
}
